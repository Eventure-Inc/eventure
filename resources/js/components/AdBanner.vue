<script setup lang="ts">
defineProps<{
    image: string;
    url: string;
    alt: string;
    wide?: boolean;
}>();
</script>

<template>
    <a
        :href="url"
        target="_blank"
        rel="noopener noreferrer"
        class="block transition hover:opacity-80"
    >
        <img
            :src="image"
            :alt="alt"
            class="w-full rounded-xl object-contain"
            :class="wide ? 'aspect-[728/90]' : 'aspect-[160/600]'"
        />
    </a>
</template>
