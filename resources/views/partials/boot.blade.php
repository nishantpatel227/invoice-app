{{-- While the app downloads, the logo draws itself. It goes away by itself once Vue fills #app. Fast loads never show it. --}}
<div @class(['boot', 'boot-home' => $page['component'] === 'Welcome']) aria-hidden="true">
    <svg viewBox="8 3 51 57" width="72" height="80">
        <defs><linearGradient id="boot-leaf" x1="1" y1="0" x2="0" y2="1"><stop stop-color="#7fdcff"/><stop offset="1" stop-color="#2e8be6"/></linearGradient></defs>
        <path class="p" d="M15 6H29V19A10 10 0 0 0 39 29H52V53A7 7 0 0 1 45 60H15A7 7 0 0 1 8 53V13A7 7 0 0 1 15 6Z"/>
        <rect class="l" x="16.25" y="35.25" width="27.5" height="5.5" rx="2.75"/>
        <rect class="l l2" x="16.25" y="46.25" width="18.5" height="5.5" rx="2.75"/>
        <path class="f" fill="url(#boot-leaf)" d="M35 23V15A12 12 0 0 1 47 3H59V11A12 12 0 0 1 47 23Z"/>
    </svg>
</div>
<style>
    .boot { display: none; }
    #app:empty ~ .boot { position: fixed; inset: 0; display: grid; place-items: center; background: #f7fafd; animation: boot-in .3s .2s both; }
    .boot svg { overflow: visible; }
    .boot .p { fill: #2b59c3; }
    .boot .l { fill: #f7fafd; }
    [data-theme='dark'] #app:empty ~ .boot { background: #141926; }
    [data-theme='dark'] .boot .p { fill: #fff; }
    [data-theme='dark'] .boot .l { fill: #141926; }
    #app:empty ~ .boot-home { background: #d3eaff; }
    .boot-home .l { fill: #d3eaff; }
    [data-theme='dark'] #app:empty ~ .boot-home { background: #1a2138; }
    [data-theme='dark'] .boot-home .l { fill: #1a2138; }
    .boot .l, .boot .f { transform-box: fill-box; }
    .boot .l { transform-origin: 0 50%; animation: boot-write var(--dur-loop, 1.8s) var(--ease-out, cubic-bezier(.22,1,.36,1)) infinite both; }
    .boot .l2 { animation-delay: .18s; }
    .boot .f { transform-origin: 0 100%; animation: boot-leaf var(--dur-loop, 1.8s) var(--ease-out, cubic-bezier(.22,1,.36,1)) .36s infinite both; }
    @keyframes boot-in { from { opacity: 0; } }
    @keyframes boot-write { 0% { transform: scaleX(0); } 45%, 85% { transform: none; opacity: 1; } 100% { transform: none; opacity: 0; } }
    @keyframes boot-leaf { 0% { transform: scale(0) rotate(-40deg); } 45%, 85% { transform: none; opacity: 1; } 100% { transform: none; opacity: 0; } }
    @media (prefers-reduced-motion: reduce) { .boot * { animation: none !important; } }
</style>
