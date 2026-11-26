<?php

namespace App\Actions\Events;

use Illuminate\Http\UploadedFile;

class CoverImageRules
{
    /**
     * The largest cover photo the app itself accepts, in kilobytes.
     */
    public const int APP_MAX_KILOBYTES = 5120;

    /**
     * The largest cover photo that can actually arrive, in kilobytes: the
     * app's own limit, or PHP's upload limit when that's lower. PHP throws
     * away anything over its limit before the app sees it, so the form
     * must never promise more than this (local PHP often allows only 2 MB).
     */
    public function maxKilobytes(): int
    {
        $phpLimitKilobytes = intdiv((int) UploadedFile::getMaxFilesize(), 1024);

        return $phpLimitKilobytes > 0
            ? min(self::APP_MAX_KILOBYTES, $phpLimitKilobytes)
            : self::APP_MAX_KILOBYTES;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'cover_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', "max:{$this->maxKilobytes()}"],
        ];
    }

    /**
     * Messages that say what went wrong with the photo, never blaming AI.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        $limit = $this->limitLabel();

        return [
            'cover_image.uploaded' => __('This photo couldn\'t be uploaded. It may be larger than :limit; try a smaller one.', ['limit' => $limit]),
            'cover_image.max' => __('This photo is too large. Covers can be up to :limit.', ['limit' => $limit]),
            'cover_image.image' => __('Covers must be a JPG, PNG or WebP image.'),
            'cover_image.mimes' => __('Covers must be a JPG, PNG or WebP image.'),
        ];
    }

    private function limitLabel(): string
    {
        $megabytes = $this->maxKilobytes() / 1024;

        return (fmod($megabytes, 1.0) === 0.0 ? (string) (int) $megabytes : number_format($megabytes, 1)).' MB';
    }
}
