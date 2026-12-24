<script setup lang="ts">
// Three steps, each beside its own piece of one invoice: side by side the pieces join into a single sheet.
import { FileCheck2 } from 'lucide-vue-next';
import { onMounted, onUnmounted, ref } from 'vue';

const sheetEnd = ref<HTMLElement | null>(null);
const seen = ref(false);
let observer: IntersectionObserver | undefined;
onMounted(() => {
    observer = new IntersectionObserver(
        ([entry]) => {
            if (!entry.isIntersecting) return;
            seen.value = true;
            observer?.disconnect();
        },
        { rootMargin: '0px 0px -90px 0px', threshold: 1 }, // above the phone's address bar
    );
    observer.observe(sheetEnd.value!);
});
onUnmounted(() => observer?.disconnect());
</script>

<template>
    <section aria-labelledby="h-steps">
        <h2 id="h-steps">How it works</h2>
        <ol>
            <li>
                <div class="step">
                    <h3><span aria-hidden="true">1</span>Add your details</h3>
                    <p>Your business name, address, tax number and logo.</p>
                </div>
                <div class="piece" aria-hidden="true">
                    <div class="between items-start">
                        <div class="flex items-center gap-3">
                            <span class="mark">MS</span>
                            <span><b class="block">Marlow Studio</b>18 Elbow Dr, Calgary, AB</span>
                        </div>
                        <div class="text-right"><b class="name block">Invoice</b>INV-001</div>
                    </div>
                </div>
            </li>
            <li>
                <div class="step">
                    <h3><span aria-hidden="true">2</span>Add your client and what you charged</h3>
                    <p>Line items with quantity and rate. Tax is worked out for you.</p>
                </div>
                <div class="piece" aria-hidden="true">
                    <div><b class="block">Bill to</b>Harbour &amp; Pine Café</div>
                    <div class="between head"><b>Description</b><b>Amount</b></div>
                    <div class="between line">Brand identity<span>$2,400.00</span></div>
                    <div class="between line">Menu design<span>$600.00</span></div>
                    <div class="between line"><b>GST 5%</b><span>$150.00</span></div>
                </div>
            </li>
            <li>
                <div class="step">
                    <h3><span aria-hidden="true">3</span>Download the PDF</h3>
                    <p>Save it and send it to your client.</p>
                </div>
                <div ref="sheetEnd" class="piece last" aria-hidden="true">
                    <div class="between total"><b>Total</b><b>$3,150.00</b></div>
                    <span class="file" :class="{ out: seen }"><FileCheck2 class="h-5 w-5" />INV-001.pdf</span>
                </div>
            </li>
        </ol>
    </section>
</template>

<style scoped>
h2 {
    font-family: 'Mona Sans Variable', var(--font-sans);
    font-size: clamp(2.25rem, 5vw, 3.75rem);
    font-stretch: 118%;
    font-weight: 700;
    line-height: 1;
    letter-spacing: -0.04em;
    word-spacing: 0.06em;
}
ol {
    display: grid;
    gap: 32px;
    margin-top: 28px;
}
li {
    display: grid;
    gap: 14px;
}
h3 {
    display: flex;
    font-size: 20px;
    font-weight: 600;
    line-height: 1.25;
}
h3 span {
    flex: none;
    width: 26px;
    font-family: 'Mona Sans Variable', var(--font-sans);
    font-stretch: 118%;
    font-weight: 700;
}
.step p {
    margin-top: 4px;
    padding-left: 26px;
    color: var(--muted-foreground);
    text-wrap: pretty;
}
/* White at night too, like the invoice above */
.piece {
    display: flex;
    flex-direction: column;
    justify-content: center;
    padding: 18px;
    background: #ffffff;
    box-shadow: var(--shadow-lg);
    color: #334155;
    font-size: 14px;
    font-variant-numeric: tabular-nums;
}
li:first-child .piece {
    border-radius: 14px 14px 0 0;
}
li:last-child .piece {
    border-radius: 0 0 14px 14px;
}
.piece b {
    color: #0f172a;
    font-weight: 600;
}
.between {
    display: flex;
    justify-content: space-between;
    gap: 12px;
}
.mark {
    display: grid;
    place-items: center;
    flex: none;
    width: 44px;
    height: 44px;
    border-radius: 10px;
    background: #0f1f56;
    color: #ffffff;
    font-weight: 700;
}
.piece .name {
    font-size: 20px;
    font-weight: 700;
    line-height: 1.2;
}
.head {
    margin-top: 12px;
    padding: 8px 12px;
    border-radius: 6px;
    background: #0f1f56;
}
.head b {
    color: #ffffff;
}
.line {
    padding: 9px 12px;
}
.line + .line {
    border-top: 1px solid #e2e8f0;
}
.total {
    padding-inline: 12px;
}
.piece .total b {
    font-size: 18px;
    font-weight: 700;
}
/* The finished file hangs off the bottom of the sheet */
.last {
    position: relative;
    padding-bottom: 40px;
}
.file {
    position: absolute;
    right: 18px;
    bottom: -22px;
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 11px 18px;
    border-radius: 12px;
    background: #0f1f56;
    box-shadow: 0 14px 26px -12px rgb(15 31 86 / 0.6);
    color: #ffffff;
    font-size: 16px;
    font-weight: 600;
}
[data-theme='dark'] .file {
    background: #2b63d9;
}
/* Once it's in view it prints out of the sheet, start to finish */
@media (prefers-reduced-motion: no-preference) {
    .file {
        clip-path: inset(0 -40px 100%);
        transition: clip-path 0.7s var(--ease-out) 0.25s;
    }
    .file.out {
        clip-path: inset(0 -40px -40px);
    }
}
@media (min-width: 64rem) {
    ol {
        gap: 0;
        margin-top: 40px;
        isolation: isolate;
        position: relative;
    }
    /* One shadow for the whole sheet */
    ol::before {
        content: '';
        position: absolute;
        inset: 0 0 0 auto;
        z-index: -1;
        width: 600px;
        border-radius: 14px;
        box-shadow: var(--shadow-lg);
    }
    li {
        grid-template-columns: 1fr 600px;
        align-items: center;
        gap: 64px;
    }
    h3 {
        font-size: 24px;
    }
    h3 span {
        width: 36px;
    }
    .step p {
        padding-left: 36px;
        font-size: 18px;
    }
    .piece {
        padding: 24px 40px;
        box-shadow: none;
        font-size: 16px;
    }
    li:first-child .piece {
        padding-top: 40px;
    }
    .last {
        padding-bottom: 56px;
    }
    .piece .name {
        font-size: 28px;
    }
    .file {
        right: 40px;
    }
}
</style>
