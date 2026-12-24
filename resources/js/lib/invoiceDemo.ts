import { onUnmounted, ref } from 'vue';

/** What the example has "typed" so far. It only fills placeholders and the preview, never the visitor's form. */
export interface DemoText {
    from_name: string;
    to_name: string;
    description: string;
    rate: string;
}

const examples: DemoText[] = [
    { from_name: 'Marlow Studio', to_name: 'Harbour & Pine Café', description: 'Brand identity', rate: '2400' },
    { from_name: 'Northside Plumbing', to_name: 'Priya Shah', description: 'Kitchen sink repair', rate: '385' },
    { from_name: 'Luna Photography', to_name: 'Sam & Alex', description: 'Wedding photos', rate: '1950' },
];
const blank = (): DemoText => ({ from_name: '', to_name: '', description: '', rate: '' });

/**
 * The home page types a few example invoices by itself, then stops and invites the visitor to start.
 * `point` moves the pretend cursor to a field. Call `takeOver` the moment the visitor touches the form.
 */
export function useInvoiceDemo(point: (field: keyof DemoText) => void) {
    /** typing: the example is running. invite: it finished, over to you. yours: the visitor's own invoice. */
    const mode = ref<'typing' | 'invite' | 'yours'>('yours');
    const text = ref(blank());
    let timer: number | undefined;
    const wait = (ms: number) => new Promise<void>((next) => (timer = window.setTimeout(next, ms)));

    async function start() {
        if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        mode.value = 'typing';
        await wait(900);
        for (const example of examples) {
            text.value = blank();
            for (const field of Object.keys(example) as (keyof DemoText)[]) {
                point(field);
                await wait(550);
                for (const letter of example[field]) {
                    text.value[field] += letter;
                    await wait(35 + Math.random() * 55);
                }
                await wait(200);
            }
            await wait(1600);
        }
        mode.value = 'invite';
        point('from_name');
    }
    // The pending wait never finishes, so the example stops exactly where it is
    function takeOver() {
        window.clearTimeout(timer);
        mode.value = 'yours';
        text.value = blank();
    }
    onUnmounted(() => window.clearTimeout(timer));

    return { mode, text, start, takeOver };
}
