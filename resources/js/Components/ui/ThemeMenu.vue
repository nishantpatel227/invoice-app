<script setup lang="ts">
import {
    DropdownMenuRoot,
    DropdownMenuTrigger,
    DropdownMenuPortal,
    DropdownMenuContent,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuItemIndicator,
} from 'reka-ui';
import { Check, Monitor, Moon, Sun } from 'lucide-vue-next';
import { computed } from 'vue';
import { themeOptions, useTheme, type ThemePref } from '@/lib/theme';

const { pref, deviceDark, mode, set } = useTheme();
const icons = { light: Sun, dark: Moon, system: Monitor };
const current = computed(() => (pref.value === 'system' ? Monitor : mode.value === 'dark' ? Moon : Sun));
</script>

<template>
    <DropdownMenuRoot>
        <DropdownMenuTrigger class="btn-icon hdr-icon relative" aria-label="Appearance"
            ><component :is="current" class="h-5 w-5"
        /></DropdownMenuTrigger>
        <DropdownMenuPortal>
            <DropdownMenuContent align="end" :side-offset="8" class="menu pop w-64">
                <DropdownMenuLabel class="px-3 pt-2 pb-1 text-xs font-medium text-muted-foreground">Appearance</DropdownMenuLabel>
                <DropdownMenuRadioGroup :model-value="pref" @update:model-value="(v) => set(v as ThemePref)">
                    <DropdownMenuRadioItem
                        v-for="o in themeOptions"
                        :key="o.value"
                        :value="o.value"
                        class="menu-i data-[state=checked]:font-medium data-[state=checked]:text-primary-soft-foreground"
                    >
                        <component :is="icons[o.value]" class="ic" />{{ o.label }}
                        <DropdownMenuItemIndicator class="ml-auto"><Check class="ic" /></DropdownMenuItemIndicator>
                    </DropdownMenuRadioItem>
                </DropdownMenuRadioGroup>
                <p class="px-3 pt-1 pb-2 text-xs text-muted-foreground">
                    Your device is set to {{ deviceDark ? 'dark' : 'light' }} mode{{ pref === 'system' ? ', so InvoFlow follows it.' : '.' }}
                </p>
            </DropdownMenuContent>
        </DropdownMenuPortal>
    </DropdownMenuRoot>
</template>
