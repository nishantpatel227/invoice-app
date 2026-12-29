<script setup lang="ts">
import { DropdownMenuContent, DropdownMenuItem, DropdownMenuPortal, DropdownMenuRoot, DropdownMenuTrigger } from 'reka-ui';
import { ChevronDown } from 'lucide-vue-next';
import type { AdminActionSpec } from '@/lib/admin';

export interface MenuAction {
    label: string;
    spec: AdminActionSpec;
}
defineProps<{ label: string; items: MenuAction[]; small?: boolean }>();
defineEmits<{ pick: [AdminActionSpec] }>();
</script>

<template>
    <DropdownMenuRoot v-if="items.length">
        <DropdownMenuTrigger class="btn-secondary" :class="small && 'btn-sm border border-border'"
            >{{ label }}<ChevronDown class="ic"
        /></DropdownMenuTrigger>
        <DropdownMenuPortal>
            <DropdownMenuContent align="end" :side-offset="4" class="menu pop">
                <DropdownMenuItem
                    v-for="i in items"
                    :key="i.label"
                    class="menu-i"
                    :class="i.spec.danger && 'text-destructive'"
                    @select="$emit('pick', i.spec)"
                    >{{ i.label }}</DropdownMenuItem
                >
            </DropdownMenuContent>
        </DropdownMenuPortal>
    </DropdownMenuRoot>
</template>
