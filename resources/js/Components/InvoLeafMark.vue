<script setup lang="ts">
import { useId } from 'vue';
import { firstLogoDraw } from '@/lib/logoDraw';

// Each logo needs its own id: a gradient inside a hidden logo does not paint the visible one
const leaf = useId();
// Every logo moves the same way: it draws once per visit, and its leaf sways on hover and while a page loads
const draw = firstLogoDraw();
</script>

<template>
    <svg xmlns="http://www.w3.org/2000/svg" aria-hidden="true" class="logo-draw" :class="!draw && 'drawn'" viewBox="8 3 51 57">
        <defs>
            <linearGradient :id="leaf" x1="1" y1="0" x2="0" y2="1">
                <stop stop-color="#7fdcff" />
                <stop offset="1" stop-color="#2e8be6" />
            </linearGradient>
        </defs>
        <path
            fill-rule="evenodd"
            class="fill-[#2b59c3] dark:fill-white"
            d="M15 6H29V19A10 10 0 0 0 39 29H52V53A7 7 0 0 1 45 60H15A7 7 0 0 1 8 53V13A7 7 0 0 1 15 6ZM19 35.25H41A2.75 2.75 0 0 1 41 40.75H19A2.75 2.75 0 0 1 19 35.25ZM19 46.25H32A2.75 2.75 0 0 1 32 51.75H19A2.75 2.75 0 0 1 19 46.25Z"
        />
        <!-- Covers the two written lines, then slides off them (see .logo-draw in app.css) -->
        <path class="ink ink-1 fill-[#2b59c3] dark:fill-white" d="M15.5 34.5H44.5V41.5H15.5Z" />
        <path class="ink ink-2 fill-[#2b59c3] dark:fill-white" d="M15.5 45.5H35.5V52.5H15.5Z" />
        <path class="leaf" :fill="`url(#${leaf})`" d="M35 23V15A12 12 0 0 1 47 3H59V11A12 12 0 0 1 47 23Z" />
    </svg>
</template>
