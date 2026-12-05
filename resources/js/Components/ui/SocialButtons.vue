<script setup lang="ts">
import socialRoutes from '@/routes/social';
// "Continue with Google / Microsoft". Shown only for providers set up in .env.
withDefaults(defineProps<{ providers?: { key: string; label: string }[] }>(), { providers: () => [] });
</script>

<template>
    <div v-if="providers.length" class="grid gap-2">
        <a v-for="p in providers" :key="p.key" :href="socialRoutes.redirect(p.key).url" class="btn-secondary btn-lg w-full">
            <svg v-if="p.key === 'google'" class="h-5 w-5" viewBox="0 0 24 24" aria-hidden="true">
                <path fill="#4285F4" d="M23.5 12.3c0-.8-.1-1.6-.2-2.3H12v4.4h6.5c-.3 1.5-1.1 2.7-2.4 3.5v2.9h3.9c2.2-2 3.5-5 3.5-8.5z" />
                <path fill="#34A853" d="M12 24c3.2 0 6-1.1 8-2.9l-3.9-3c-1.1.7-2.5 1.2-4.1 1.2-3.1 0-5.8-2.1-6.7-5H1.3v3.1C3.3 21.4 7.4 24 12 24z" />
                <path fill="#FBBC05" d="M5.3 14.3c-.2-.7-.4-1.5-.4-2.3s.1-1.6.4-2.3V6.6H1.3C.5 8.2 0 10 0 12s.5 3.8 1.3 5.4l4-3.1z" />
                <path
                    fill="#EA4335"
                    d="M12 4.8c1.8 0 3.3.6 4.6 1.8l3.4-3.4C17.9 1.2 15.2 0 12 0 7.4 0 3.3 2.6 1.3 6.6l4 3.1c.9-2.9 3.6-4.9 6.7-4.9z"
                />
            </svg>
            <svg v-else class="h-5 w-5" viewBox="0 0 24 24" aria-hidden="true">
                <path fill="#F25022" d="M1 1h10.5v10.5H1z" />
                <path fill="#7FBA00" d="M12.5 1H23v10.5H12.5z" />
                <path fill="#00A4EF" d="M1 12.5h10.5V23H1z" />
                <path fill="#FFB900" d="M12.5 12.5H23V23H12.5z" />
            </svg>
            Continue with {{ p.label }}
        </a>
        <div class="my-3 flex items-center gap-3 text-xs text-muted-foreground">
            <span class="h-px flex-1 bg-border"></span>or<span class="h-px flex-1 bg-border"></span>
        </div>
    </div>
</template>
