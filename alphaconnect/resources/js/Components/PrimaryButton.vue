<template>
    <button
        class="inline-flex items-center justify-center rounded-xl border border-transparent px-5 py-2.5 text-xs font-bold uppercase tracking-wider transition-all duration-200 shadow-md shadow-[var(--brand)]/20 hover:shadow-lg hover:shadow-[var(--brand)]/30 hover:brightness-105 active:scale-[0.98] disabled:opacity-50 disabled:cursor-not-allowed disabled:pointer-events-none focus:outline-none focus:ring-2 focus:ring-[var(--brand)]/50 focus:ring-offset-2"
        style="background-color: var(--action-primary-bg); color: var(--action-primary-fg);"
    >
        <slot />
    </button>
</template>
