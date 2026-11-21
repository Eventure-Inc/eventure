/**
 * A small WebGL2 renderer for the app's interactive "liquid silk"
 * background: one full-screen fragment shader, no libraries.
 *
 * The look is built from domain-warped value noise (noise fed through
 * noise) shaped into slow folds. Surface normals come from the
 * exact gradient of that height field, which gives the glossy,
 * refractive lighting. The cursor bends the field like a soft lens and
 * pulls the light toward it, with damping so it never snaps.
 *
 * Inertia remounts the page layout on every visit, so the renderer is a
 * singleton: its canvas (and GL context) is reused and simply moved
 * into whichever page is showing, and the animation never restarts.
 */

export type LiquidColors = {
    /** Darkest tone, used behind content. */
    base: string;
    /** Deep background tone toward the top. */
    deep: string;
    /** Main highlight color. */
    primary: string;
    /** Secondary highlight color. */
    secondary: string;
    /** Rare accent, used sparingly in the brightest folds. */
    accent: string;
};

export type LiquidOptions = {
    /** 0–1: how much of the artwork shows over the base color. */
    intensity: number;
    /** Multiplier on the flow speed. */
    speed: number;
    /** 0–1: how strongly the cursor bends the surface. */
    mouseStrength: number;
    colors: LiquidColors;
    /** Drawing-buffer size relative to CSS pixels (the result is soft anyway). */
    resolutionScale: number;
    maxFps: number;
    /** Draw a single still frame instead of animating. */
    still: boolean;
};

const VERTEX_SHADER = `#version 300 es
in vec2 aPosition;
out vec2 vUv;

void main() {
    vUv = aPosition * 0.5 + 0.5;
    gl_Position = vec4(aPosition, 0.0, 1.0);
}`;

const FRAGMENT_SHADER = `#version 300 es
precision highp float;

in vec2 vUv;
out vec4 fragColor;

uniform vec2 uResolution;
uniform float uTime;
uniform vec2 uMouse;
uniform float uMouseEnergy;
uniform float uMouseStrength;
uniform float uIntensity;
uniform vec3 uBase;
uniform vec3 uDeep;
uniform vec3 uPrimary;
uniform vec3 uSecondary;
uniform vec3 uAccent;

float hash(vec2 p) {
    p = fract(p * vec2(234.34, 435.345));
    p += dot(p, p + 34.23);
    return fract(p.x * p.y);
}

/**
 * Value noise and its exact gradient: vec3(value, d/dx, d/dy).
 */
vec3 noised(vec2 p) {
    vec2 i = floor(p);
    // Not fract(p): some GPU compilers (ANGLE on Direct3D) evaluate p
    // separately for floor() and fract() with different rounding, so on a
    // cell edge i can be the next cell while f is still ~1. The noise then
    // jumps to the far corner for a pixel, which the lighting turned into
    // a flickering dot. Deriving f from i keeps the field continuous.
    vec2 f = p - i;
    vec2 u = f * f * f * (f * (f * 6.0 - 15.0) + 10.0);
    vec2 du = 30.0 * f * f * (f * (f - 2.0) + 1.0);

    float a = hash(i);
    float b = hash(i + vec2(1.0, 0.0));
    float c = hash(i + vec2(0.0, 1.0));
    float d = hash(i + vec2(1.0, 1.0));
    float k = a - b - c + d;

    return vec3(
        a + (b - a) * u.x + (c - a) * u.y + k * u.x * u.y,
        du * (vec2(b - a, c - a) + k * u.yx)
    );
}

/** Three octaves of noise, with the gradient carried through each turn. */
vec3 fbmd(vec2 p) {
    vec3 sum = vec3(0.0);
    float amplitude = 0.5;
    mat2 octave = mat2(0.8, -0.6, 0.6, 0.8) * 2.02;
    mat2 jacobian = mat2(1.0);

    for (int i = 0; i < 3; i++) {
        vec3 n = noised(p);
        sum += amplitude * vec3(n.x, n.yz * jacobian);
        p = octave * p + 17.0;
        jacobian = octave * jacobian;
        amplitude *= 0.5;
    }

    return sum;
}

/** A matrix whose rows are the two given gradients. */
mat2 rows(vec2 first, vec2 second) {
    return mat2(first.x, second.x, first.y, second.y);
}

void main() {
    float aspect = uResolution.x / uResolution.y;
    vec2 uv = vUv;
    vec2 p = vec2(uv.x * aspect, uv.y);
    vec2 mouse = vec2(uMouse.x * aspect, uMouse.y);
    float t = uTime;

    // The cursor: a soft lens that swells the surface around it.
    vec2 toMouse = p - mouse;
    float mouseDistance = length(toMouse);
    float lens = exp(-mouseDistance * mouseDistance * 7.0) * uMouseStrength;
    float pull = lens * (0.22 + uMouseEnergy * 0.35);
    p -= toMouse * pull;
    mat2 lensJacobian = mat2(1.0 - pull) + 14.0 * pull * outerProduct(toMouse, toMouse);

    // Long, diagonal folds: stretch the space so the warp reads as silk.
    mat2 stretch = mat2(0.9, -0.25, 0.55, 1.5) * 0.55;
    vec2 q = stretch * p;

    // Domain warping, keeping each layer's exact gradient (in q) alongside
    // its value, so the lighting below needs no screen-space derivatives.
    vec3 w1x = fbmd(q + vec2(0.0, t * 0.06));
    vec3 w1y = fbmd(q + vec2(5.2, 1.3) - t * 0.045);
    vec2 warp1 = vec2(w1x.x, w1y.x);
    mat2 into2 = mat2(1.0) + 2.2 * rows(w1x.yz, w1y.yz);

    vec3 w2x = fbmd(q + 2.2 * warp1 + vec2(1.7, 9.2) + t * 0.035);
    vec3 w2y = fbmd(q + 2.2 * warp1 + vec2(8.3, 2.8) - t * 0.03);
    vec2 warp2 = vec2(w2x.x, w2y.x);
    vec2 warp2xGrad = w2x.yz * into2;
    mat2 into3 = mat2(1.0) + 1.8 * rows(warp2xGrad, w2y.yz * into2);

    vec3 h = fbmd(q + 1.8 * warp2);
    float height = h.x;
    vec2 heightGrad = h.yz * into3;

    // Silk: fold the height into soft ridges.
    float wave = height * 6.0 + warp2.x * 3.0 - t * 0.15;
    float rawFolds = sin(wave) * 0.5 + 0.5;
    float folds = smoothstep(0.1, 1.0, rawFolds);
    float foldRamp = clamp((rawFolds - 0.1) / 0.9, 0.0, 1.0);
    vec2 foldsGrad = (6.0 * foldRamp * (1.0 - foldRamp) / 0.9)
        * 0.5 * cos(wave) * (6.0 * heightGrad + 3.0 * warp2xGrad);
    float surface = height * 0.65 + folds * 0.35;

    // Normals from the surface's exact slope give glossy, refractive light.
    // (Screen-space dFdx/dFdy is shared by each 2x2 pixel block on many
    // GPUs, which showed up as small square dots in the lighting.)
    vec2 slope = (heightGrad * 0.65 + foldsGrad * 0.35) * stretch * lensJacobian * 0.7;
    vec3 normal = normalize(vec3(-slope, 1.0));
    vec3 light = normalize(vec3((uMouse - uv) * 0.9 + vec2(-0.25, 0.55), 0.85));
    float diffuse = max(dot(normal, light), 0.0);
    vec3 halfway = normalize(light + vec3(0.0, 0.0, 1.0));
    // pow() is undefined for a negative base, and normalize() may leave
    // normal.z a hair over 1, so keep every base inside 0-1.
    float specular = pow(clamp(dot(normal, halfway), 0.0, 1.0), 24.0);
    float edge = clamp(1.0 - normal.z, 0.0, 1.0);
    float rim = edge * edge;

    // Color: graphite to midnight, emerald and teal through the folds,
    // a breath of violet on the brightest ridges.
    vec3 color = mix(uBase, uDeep * 1.4, smoothstep(0.0, 1.0, uv.y) * 0.8 + folds * 0.2);
    float ridge = smoothstep(0.42, 0.78, surface);
    color = mix(color, uSecondary * 0.42, smoothstep(0.4, 0.75, warp2.x) * 0.5);
    color = mix(color, uPrimary * 0.55, ridge * 0.65);
    color += uPrimary * rim * 0.24;
    vec3 sheen = mix(uPrimary, uAccent, smoothstep(0.55, 0.85, warp1.y) * 0.55);
    color += sheen * specular * (0.3 + ridge) * 0.5;
    color *= 0.5 + diffuse * 0.6;
    color += uPrimary * lens * (0.025 + uMouseEnergy * 0.05);

    // Strongest at the edges and top; calm and dark where content sits.
    vec2 centered = (uv - vec2(0.5, 0.42)) * vec2(1.0, 1.25);
    float calm = smoothstep(0.7, 0.1, length(centered));
    float strength = uIntensity * mix(1.0, 0.28, calm);
    strength *= mix(0.6, 1.0, smoothstep(0.25, 1.0, uv.y));

    vec3 finalColor = mix(uBase, color, strength);

    // Tiny dither so the gradients never band.
    finalColor += (hash(gl_FragCoord.xy + t) - 0.5) / 255.0;

    fragColor = vec4(finalColor, 1.0);
}`;

/** Frame rate while nothing is interacting with the background. */
const IDLE_FPS = 30;

/** Most drawing-buffer pixels to shade per frame (about 1280 x 940). */
const MAX_PIXELS = 1_200_000;

function hexToRgb(hex: string): [number, number, number] {
    const value = Number.parseInt(hex.replace('#', ''), 16);

    return [
        ((value >> 16) & 255) / 255,
        ((value >> 8) & 255) / 255,
        (value & 255) / 255,
    ];
}

function compile(
    gl: WebGL2RenderingContext,
    type: number,
    source: string,
): WebGLShader | null {
    const shader = gl.createShader(type);

    if (!shader) {
        return null;
    }

    gl.shaderSource(shader, source);
    gl.compileShader(shader);

    if (!gl.getShaderParameter(shader, gl.COMPILE_STATUS)) {
        console.warn('[liquid] shader error', gl.getShaderInfoLog(shader));
        gl.deleteShader(shader);

        return null;
    }

    return shader;
}

type Uniforms = Record<
    | 'uResolution'
    | 'uTime'
    | 'uMouse'
    | 'uMouseEnergy'
    | 'uMouseStrength'
    | 'uIntensity'
    | 'uBase'
    | 'uDeep'
    | 'uPrimary'
    | 'uSecondary'
    | 'uAccent',
    WebGLUniformLocation | null
>;

export class LiquidRenderer {
    readonly canvas: HTMLCanvasElement;

    /** Called if the GPU drops the context, so the page can fall back. */
    onLost: (() => void) | null = null;

    private gl: WebGL2RenderingContext;
    private program: WebGLProgram;
    private buffer: WebGLBuffer | null;
    private uniforms: Uniforms;
    private options: LiquidOptions;

    private running = false;
    private frameId = 0;
    private lastFrame = 0;
    private elapsed = 0;

    /** Cursor target and the damped position that follows it (0–1, y up). */
    private mouseTarget = { x: 0.5, y: 0.7 };
    private mouse = { x: 0.5, y: 0.7 };
    private mouseEnergy = 0;

    /** Adaptive quality: slow frames lower the resolution. */
    private qualityScale = 1;
    private slowFrames = 0;

    constructor(
        canvas: HTMLCanvasElement,
        gl: WebGL2RenderingContext,
        options: LiquidOptions,
    ) {
        this.canvas = canvas;
        this.gl = gl;
        this.options = options;

        const program = gl.createProgram();
        const vertex = compile(gl, gl.VERTEX_SHADER, VERTEX_SHADER);
        const fragment = compile(gl, gl.FRAGMENT_SHADER, FRAGMENT_SHADER);

        if (!program || !vertex || !fragment) {
            throw new Error('Could not compile the background shaders.');
        }

        gl.attachShader(program, vertex);
        gl.attachShader(program, fragment);
        gl.linkProgram(program);

        if (!gl.getProgramParameter(program, gl.LINK_STATUS)) {
            throw new Error('Could not link the background shaders.');
        }

        // Linked into the program; the shader objects aren't needed again.
        gl.deleteShader(vertex);
        gl.deleteShader(fragment);
        gl.useProgram(program);
        this.program = program;

        const buffer = gl.createBuffer();
        this.buffer = buffer;
        gl.bindBuffer(gl.ARRAY_BUFFER, buffer);
        gl.bufferData(
            gl.ARRAY_BUFFER,
            new Float32Array([-1, -1, 3, -1, -1, 3]),
            gl.STATIC_DRAW,
        );
        const position = gl.getAttribLocation(program, 'aPosition');
        gl.enableVertexAttribArray(position);
        gl.vertexAttribPointer(position, 2, gl.FLOAT, false, 0, 0);

        const names = [
            'uResolution',
            'uTime',
            'uMouse',
            'uMouseEnergy',
            'uMouseStrength',
            'uIntensity',
            'uBase',
            'uDeep',
            'uPrimary',
            'uSecondary',
            'uAccent',
        ] as const;
        this.uniforms = Object.fromEntries(
            names.map((name) => [name, gl.getUniformLocation(program, name)]),
        ) as Uniforms;

        window.addEventListener('pointermove', this.onPointerMove, {
            passive: true,
        });
        window.addEventListener('resize', this.onResize, { passive: true });
        document.addEventListener('visibilitychange', this.onVisibility);

        this.applyColors();
        this.resize();
    }

    setOptions(options: Partial<LiquidOptions>) {
        this.options = { ...this.options, ...options };
        this.applyColors();
        this.resize();

        if (!this.running) {
            this.draw();
        }
    }

    start() {
        if (this.running) {
            return;
        }

        this.running = true;
        this.lastFrame = performance.now();
        this.draw();

        if (!this.options.still) {
            this.frameId = requestAnimationFrame(this.tick);
        }
    }

    stop() {
        this.running = false;
        cancelAnimationFrame(this.frameId);
    }

    /** Stops for good and frees the GPU memory, listeners and context. */
    dispose() {
        this.stop();
        window.removeEventListener('pointermove', this.onPointerMove);
        window.removeEventListener('resize', this.onResize);
        document.removeEventListener('visibilitychange', this.onVisibility);

        const { gl } = this;
        gl.deleteBuffer(this.buffer);
        gl.deleteProgram(this.program);
        gl.getExtension('WEBGL_lose_context')?.loseContext();
        this.canvas.remove();
    }

    private onPointerMove = (event: PointerEvent) => {
        if (event.pointerType !== 'mouse') {
            return;
        }

        const x = event.clientX / window.innerWidth;
        const y = 1 - event.clientY / window.innerHeight;
        const moved = Math.hypot(
            x - this.mouseTarget.x,
            y - this.mouseTarget.y,
        );

        this.mouseTarget = { x, y };
        this.mouseEnergy = Math.min(1, this.mouseEnergy + moved * 4);
    };

    private onResize = () => {
        this.resize();

        // Resizing clears the canvas. Redraw at once, or a cleared (black)
        // frame can be shown before the throttled loop draws again.
        if (this.running) {
            this.draw();
        }
    };

    private onVisibility = () => {
        // Always cancel first, so a repeated "visible" never starts a
        // second animation loop.
        cancelAnimationFrame(this.frameId);

        if (!document.hidden && this.running && !this.options.still) {
            this.lastFrame = performance.now();
            this.frameId = requestAnimationFrame(this.tick);
        }
    };

    private resize() {
        let scale =
            Math.min(window.devicePixelRatio || 1, 2) *
            this.options.resolutionScale *
            this.qualityScale;

        // Cost grows with pixel count; big and high-density screens get the
        // same budget, since the soft image hides the difference.
        const pixels = window.innerWidth * window.innerHeight * scale * scale;

        if (pixels > MAX_PIXELS) {
            scale *= Math.sqrt(MAX_PIXELS / pixels);
        }

        const width = Math.max(1, Math.round(window.innerWidth * scale));
        const height = Math.max(1, Math.round(window.innerHeight * scale));

        if (this.canvas.width !== width || this.canvas.height !== height) {
            this.canvas.width = width;
            this.canvas.height = height;
            this.gl.viewport(0, 0, width, height);
        }

        this.gl.uniform2f(this.uniforms.uResolution, width, height);
    }

    private applyColors() {
        const { gl, uniforms } = this;
        const { colors } = this.options;

        gl.uniform3fv(uniforms.uBase, hexToRgb(colors.base));
        gl.uniform3fv(uniforms.uDeep, hexToRgb(colors.deep));
        gl.uniform3fv(uniforms.uPrimary, hexToRgb(colors.primary));
        gl.uniform3fv(uniforms.uSecondary, hexToRgb(colors.secondary));
        gl.uniform3fv(uniforms.uAccent, hexToRgb(colors.accent));
    }

    private tick = (now: number) => {
        if (!this.running) {
            return;
        }

        this.frameId = requestAnimationFrame(this.tick);

        const delta = now - this.lastFrame;

        if (delta < 1000 / this.frameRate() - 1) {
            return;
        }

        this.lastFrame = now;
        this.adaptQuality(delta);

        // Cap the step so returning to a background tab doesn't jump.
        const seconds = Math.min(delta, 100) / 1000;
        this.elapsed += seconds * this.options.speed;

        // Damped cursor follow, and the stir from moving it fading out.
        const follow = 1 - Math.pow(0.04, seconds);
        this.mouse.x += (this.mouseTarget.x - this.mouse.x) * follow;
        this.mouse.y += (this.mouseTarget.y - this.mouse.y) * follow;
        this.mouseEnergy *= Math.pow(0.25, seconds);

        this.draw();
    };

    /**
     * Full frame rate while the cursor is moving or the lens is settling;
     * otherwise the flow is slow enough that 30 fps looks the same and
     * halves the GPU work.
     */
    private frameRate(): number {
        const settling =
            this.mouseEnergy > 0.01 ||
            Math.abs(this.mouseTarget.x - this.mouse.x) > 0.001 ||
            Math.abs(this.mouseTarget.y - this.mouse.y) > 0.001;

        return settling
            ? this.options.maxFps
            : Math.min(this.options.maxFps, IDLE_FPS);
    }

    /** Several slow frames in a row lower the resolution, down to a floor. */
    private adaptQuality(delta: number) {
        const budget = (1000 / this.frameRate()) * 1.6;

        // A long stall means the browser paused us (a background window,
        // a busy main thread), not that the GPU is slow: ignore it.
        if (delta > 250) {
            return;
        }

        this.slowFrames = delta > budget ? this.slowFrames + 1 : 0;

        if (this.slowFrames > 20 && this.qualityScale > 0.5) {
            this.qualityScale = Math.max(0.5, this.qualityScale * 0.8);
            this.slowFrames = 0;
            this.resize();
        }
    }

    private draw() {
        const { gl, uniforms, options } = this;

        gl.uniform1f(uniforms.uTime, this.elapsed);
        gl.uniform2f(uniforms.uMouse, this.mouse.x, this.mouse.y);
        gl.uniform1f(uniforms.uMouseEnergy, this.mouseEnergy);
        gl.uniform1f(uniforms.uMouseStrength, options.mouseStrength);
        gl.uniform1f(uniforms.uIntensity, options.intensity);
        gl.drawArrays(gl.TRIANGLES, 0, 3);
    }
}

let shared: LiquidRenderer | null | undefined;
let releaseTimer: ReturnType<typeof setTimeout> | undefined;

/** How long an unused renderer is kept for the next page to pick up. */
const RELEASE_AFTER_MS = 15_000;

/**
 * Called when the last background unmounts. Page visits remount it
 * within milliseconds and keep the same renderer; if nothing does for a
 * while (e.g. after signing out), its GPU resources are freed.
 */
export function releaseLiquidRenderer() {
    clearTimeout(releaseTimer);
    releaseTimer = setTimeout(() => {
        shared?.dispose();
        shared = undefined;
    }, RELEASE_AFTER_MS);
}

/**
 * The shared renderer, created on first use. Null when WebGL2 isn't
 * available or the shaders fail, so callers can fall back.
 */
export function getLiquidRenderer(
    options: LiquidOptions,
): LiquidRenderer | null {
    clearTimeout(releaseTimer);

    if (shared !== undefined) {
        shared?.setOptions(options);

        return shared;
    }

    try {
        const canvas = document.createElement('canvas');
        const gl = canvas.getContext('webgl2', {
            alpha: false,
            antialias: false,
            depth: false,
            stencil: false,
            powerPreference: 'low-power',
            preserveDrawingBuffer: false,
        });

        const renderer = gl ? new LiquidRenderer(canvas, gl, options) : null;
        shared = renderer;

        canvas.addEventListener('webglcontextlost', (event) => {
            event.preventDefault();

            // Only a renderer still in use matters: one we disposed on
            // purpose loses its context too, after a new one may exist.
            if (renderer === null || shared !== renderer) {
                return;
            }

            shared = null;
            renderer.stop();
            renderer.onLost?.();
            canvas.remove();
        });
    } catch (error) {
        console.warn('[liquid] background unavailable', error);
        shared = null;
    }

    return shared;
}
