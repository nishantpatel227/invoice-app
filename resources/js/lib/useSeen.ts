import { onMounted, onUnmounted, ref, type Ref } from 'vue';

/** Turns true once, when the element has scrolled into view (above the phone's address bar), to start a one-time animation. */
export function useSeen(target: Ref<HTMLElement | null>, threshold = 1) {
    const seen = ref(false);
    let observer: IntersectionObserver | undefined;
    onMounted(() => {
        observer = new IntersectionObserver(
            ([entry]) => {
                if (!entry.isIntersecting) return;
                seen.value = true;
                observer?.disconnect();
            },
            { rootMargin: '0px 0px -90px 0px', threshold },
        );
        observer.observe(target.value!);
    });
    onUnmounted(() => observer?.disconnect());

    return seen;
}
