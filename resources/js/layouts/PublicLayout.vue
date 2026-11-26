<script setup lang="ts">
/**
 * The frame for public pages that signed-out visitors can read: the app's
 * background, the logo, and a way in. Signed-in members see these pages
 * inside AppLayout instead.
 */
import BrandMark from '@/components/BrandMark.vue';
import LiquidAtmosphere from '@/components/LiquidAtmosphere.vue';
import { login, register } from '@/routes';
import { Link } from '@inertiajs/vue3';
</script>

<template>
    <div class="relative isolate min-h-screen text-neutral-200">
        <LiquidAtmosphere />

        <header
            class="sticky top-0 z-[15] border-b border-white/[0.06] bg-graphite-950/60 backdrop-blur-md backdrop-saturate-150"
        >
            <nav class="shell flex h-16 items-center gap-3" aria-label="Main">
                <Link
                    :href="login()"
                    class="group/logo flex items-center rounded-xl focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-emerald-300"
                >
                    <BrandMark />
                </Link>
                <div class="ml-auto flex items-center gap-2">
                    <Link :href="login()" class="btn btn-ghost">Sign in</Link>
                    <Link :href="register()" class="btn btn-primary">
                        Create account
                    </Link>
                </div>
            </nav>
        </header>

        <main class="relative">
            <slot />
        </main>
    </div>
</template>
