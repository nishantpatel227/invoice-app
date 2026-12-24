<script setup lang="ts">
// The "⋯" on a list row: edit, and delete kept away from stray taps
import { DropdownMenuContent, DropdownMenuItem, DropdownMenuPortal, DropdownMenuRoot, DropdownMenuTrigger } from 'reka-ui';
import { Ellipsis, Pencil, Trash2 } from 'lucide-vue-next';

defineOptions({ inheritAttrs: false });
defineProps<{ label: string }>();
defineEmits<{ edit: []; delete: [] }>();
</script>

<template>
    <DropdownMenuRoot>
        <DropdownMenuTrigger class="btn-icon" v-bind="$attrs" :aria-label="`Actions for ${label}`"><Ellipsis class="ic" /></DropdownMenuTrigger>
        <DropdownMenuPortal>
            <DropdownMenuContent align="end" :side-offset="4" class="menu pop">
                <DropdownMenuItem class="menu-i" @select="$emit('edit')"><Pencil class="ic text-muted-foreground" />Edit</DropdownMenuItem>
                <DropdownMenuItem class="menu-i text-destructive" @select="$emit('delete')"><Trash2 class="ic" />Delete</DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenuPortal>
    </DropdownMenuRoot>
</template>
