<?php

namespace App\Actions\EventPlanner;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AskGemini
{
    /**
     * Send a conversation to the Gemini text model and get back JSON that
     * follows the given schema. The caller still validates the result:
     * the schema shapes the model's answer but doesn't guarantee it.
     *
     * @param  list<array{role: 'user'|'model', text: string}>  $conversation
     * @param  array<string, mixed>  $schema  A JSON Schema for the response.
     * @return array<string, mixed>
     *
     * @throws HttpException When Gemini isn't configured or doesn't answer usefully.
     */
    public function forJson(string $instructions, array $conversation, array $schema): array
    {
        $response = $this->send(config('services.gemini.text_model'), [
            'systemInstruction' => ['parts' => [['text' => $instructions]]],
            'contents' => array_map(fn (array $turn) => [
                'role' => $turn['role'],
                'parts' => [['text' => $turn['text']]],
            ], $conversation),
            'generationConfig' => [
                'responseMimeType' => 'application/json',
                'responseJsonSchema' => $schema,
                'thinkingConfig' => ['thinkingLevel' => 'low'],
            ],
        ]);

        $text = '';

        foreach ($this->parts($response) as $part) {
            if (is_string($part['text'] ?? null)) {
                $text .= $part['text'];
            }
        }

        $decoded = json_decode($text, true);

        if (! is_array($decoded)) {
            Log::warning('Gemini returned a response that is not JSON.', ['text' => mb_substr($text, 0, 500)]);

            throw new HttpException(502, __('The AI planner gave an answer we could not read. Please try again.'));
        }

        return $decoded;
    }

    /**
     * Ask the Gemini image model for one picture, landscape by default.
     *
     * @return array{bytes: string, mime_type: string}
     *
     * @throws HttpException When Gemini isn't configured or returns no image.
     */
    public function forImage(string $prompt, string $aspectRatio = '16:9', ?string $model = null): array
    {
        $response = $this->send($model ?? config('services.gemini.image_model'), $this->imagePayload($prompt, $aspectRatio));

        return $this->imageFrom($response)
            ?? throw new HttpException(502, __('No cover image came back this time.'));
    }

    /**
     * Ask for several pictures at once, all in parallel, so four theme
     * cards take about as long as one. A picture that fails comes back as
     * null instead of failing the others.
     *
     * @param  array<string, string>  $prompts  Prompts keyed by any string.
     * @return array<string, array{bytes: string, mime_type: string}|null>
     *
     * @throws HttpException When Gemini isn't configured.
     */
    public function forImages(array $prompts, string $aspectRatio, ?string $model = null): array
    {
        $key = config('services.gemini.key');
        $model ??= config('services.gemini.image_model');

        if (! is_string($key) || $key === '' || ! is_string($model) || $model === '') {
            throw new HttpException(503, __('AI planning isn\'t set up yet. You can still enter a location yourself.'));
        }

        $responses = Http::pool(fn (Pool $pool) => array_map(
            fn (string $name, string $prompt) => $this->configure($pool->as($name), $key)
                ->post("models/{$model}:generateContent", $this->imagePayload($prompt, $aspectRatio)),
            array_keys($prompts),
            $prompts,
        ));

        $images = [];

        foreach (array_keys($prompts) as $name) {
            $response = $responses[$name] ?? null;

            if (! $response instanceof Response || $response->failed()) {
                Log::warning('A Gemini image in a batch failed.', [
                    'model' => $model,
                    'status' => $response instanceof Response ? $response->status() : null,
                    'error' => $response instanceof Response ? $response->json('error.message') : null,
                ]);
                $images[$name] = null;

                continue;
            }

            $images[$name] = $this->imageFrom($response);
        }

        return $images;
    }

    /**
     * @return array<string, mixed>
     */
    private function imagePayload(string $prompt, string $aspectRatio): array
    {
        return [
            'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
            'generationConfig' => [
                'responseModalities' => ['IMAGE'],
                'imageConfig' => ['aspectRatio' => $aspectRatio],
            ],
        ];
    }

    /**
     * @return array{bytes: string, mime_type: string}|null
     */
    private function imageFrom(Response $response): ?array
    {
        foreach ($this->parts($response) as $part) {
            $data = $part['inlineData']['data'] ?? null;
            $bytes = is_string($data) ? base64_decode($data, true) : false;

            if ($bytes !== false && $bytes !== '') {
                $mimeType = $part['inlineData']['mimeType'] ?? null;

                return [
                    'bytes' => $bytes,
                    'mime_type' => is_string($mimeType) ? $mimeType : 'image/png',
                ];
            }
        }

        return null;
    }

    /**
     * The content parts of Gemini's first candidate answer.
     *
     * @return list<array<string, mixed>>
     */
    private function parts(Response $response): array
    {
        $parts = $response->json('candidates.0.content.parts');

        return is_array($parts) ? array_values(array_filter($parts, is_array(...))) : [];
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws HttpException
     */
    private function send(mixed $model, array $payload): Response
    {
        $key = config('services.gemini.key');

        if (! is_string($key) || $key === '' || ! is_string($model) || $model === '') {
            throw new HttpException(503, __('AI planning isn\'t set up yet. You can still enter a location yourself.'));
        }

        // Gemini answers "high demand" (500/503) now and then; those pass
        // within seconds, so try up to three times.
        foreach ([0, 800, 2000] as $delayMs) {
            usleep($delayMs * 1000);

            try {
                $response = $this->client($key)->post("models/{$model}:generateContent", $payload);
            } catch (ConnectionException $exception) {
                Log::warning('Gemini could not be reached.', ['message' => $exception->getMessage()]);

                throw new HttpException(504, __('The AI planner took too long to answer. Please try again.'));
            }

            if (! in_array($response->status(), [500, 503], true)) {
                break;
            }
        }

        if ($response->failed()) {
            Log::warning('Gemini request failed.', [
                'model' => $model,
                'status' => $response->status(),
                'error' => $response->json('error.message'),
            ]);

            // Out of credits (402) or a rejected key (401/403) won't pass on
            // a retry: report AI as unavailable, so callers send the host on
            // without it instead of suggesting they try again.
            throw match (true) {
                $response->status() === 429 => new HttpException(429, __('The AI planner is busy right now. Please try again in a minute.')),
                in_array($response->status(), [401, 402, 403], true) => new HttpException(503, __('AI features aren\'t available right now. You can keep going without them.')),
                default => new HttpException(502, __('The AI planner ran into a problem. Please try again.')),
            };
        }

        return $response;
    }

    private function client(string $key): PendingRequest
    {
        // Image answers are several megabytes of base64. Guzzle would spill
        // them into a temporary file, which some local PHP servers (Herd's
        // FastCGI on Windows) can't create, so keep the body in memory.
        return $this->configure(Http::baseUrl((string) config('services.gemini.base_url')), $key);
    }

    private function configure(PendingRequest $request, string $key): PendingRequest
    {
        return $request
            ->baseUrl((string) config('services.gemini.base_url'))
            ->withOptions(['sink' => fopen('php://memory', 'w+')])
            ->withHeaders(['x-goog-api-key' => $key])
            ->acceptJson()
            ->asJson()
            ->timeout((int) config('services.gemini.timeout', 90));
    }
}
