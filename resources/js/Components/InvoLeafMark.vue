<script setup lang="ts">
import { useId } from 'vue';

// Each logo needs its own id: a gradient inside a hidden logo does not paint the visible one
const leaf = useId();
</script>

<template>
    <svg xmlns="http://www.w3.org/2000/svg" aria-hidden="true" viewBox="8 3 51 57">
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
        <path class="leaf" :fill="`url(#${leaf})`" d="M35 23V15A12 12 0 0 1 47 3H59V11A12 12 0 0 1 47 23Z" />
    </svg>
</template>
