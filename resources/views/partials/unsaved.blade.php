{{--
    Without Simplify: the same "Changes made" bar as Simplify's own, and a question before leaving with changes (P-38,
    V57). With Simplify installed, Simplify draws both itself for every element with data-simplify-unsaved, and this
    stays hidden. Include it inside the Livewire component, after the form:
    @include('simplify-hosting::partials.unsaved', ['watch' => 'data', 'save' => 'save'])
--}}
@php($u = fn (string $key) => __('simplify-hosting::unsaved.'.$key))
<div class="s-addon-unsaved" role="status" x-cloak x-show="!window.SimplifyUnsaved && (changed() || asking)" x-data="{
    base: null, asking: false, go: null, leaving: false,
    watch: @js($watch ?? 'data'), method: @js($save ?? 'save'),
    now() { try { return JSON.stringify($wire.$get(this.watch) ?? null); } catch { return null; } },
    changed() { return this.base !== null && this.now() !== this.base; },
    init() {
        setTimeout(() => (this.base = this.now()), 0);
        const el = this.$el;
        Livewire.hook('commit', ({ component, commit, succeed }) => {
            if (!el.isConnected || component.id !== $wire.$id) return;
            const calls = (commit?.calls || []).flatMap((c) => (/^(mountAction|callMountedAction)$/.test(c.method) ? [c.method, c.params?.[0]] : [c.method]));
            if (!calls.includes(this.method)) return;
            succeed(() => setTimeout(() => {
                if (Object.keys(component.snapshot?.memo?.errors || {}).length) return;
                this.base = this.now();
                this.asking = false;
                const go = this.go;
                this.go = null;
                if (go) go();
            }, 0));
        });
        addEventListener('beforeunload', (event) => {
            if (window.SimplifyUnsaved || !el.isConnected || this.leaving || !this.changed()) return;
            event.preventDefault();
            event.returnValue = '';
        });
        // The page is done with its answers and leaves (Server Maker after Create): nothing is asked any more.
        addEventListener('simplify-unsaved-done', () => (this.leaving = true));
        document.addEventListener('livewire:navigate', (event) => {
            if (window.SimplifyUnsaved || !el.isConnected || this.leaving || !this.changed() || typeof event.preventDefault !== 'function') return;
            const url = event.detail?.url?.toString?.() || event.detail?.url;
            if (!url) return;
            event.preventDefault();
            this.asking = true;
            this.go = () => { this.leaving = true; Livewire.navigate(url); };
        });
    },
    stay() { this.asking = false; this.go = null; },
    discard() { const go = this.go; this.go = null; this.leaving = true; go ? go() : location.reload(); },
    keep() { $wire.call(this.method); },
}">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 12m-9 0a9 9 0 1 0 18 0a9 9 0 1 0 -18 0"/><path d="M12 8v4"/><path d="M12 16h.01"/></svg>
    <span x-text="asking ? @js($u('leave')) : @js($u('changes_made'))"></span>
    <button type="button" x-show="asking" x-on:click="stay()">{{ $u('cancel') }}</button>
    <button type="button" x-on:click="discard()">{{ $u('discard') }}</button>
    <button type="button" class="is-primary" x-on:click="keep()">{{ $u('save') }}</button>
    @once
        <style>
            .s-addon-unsaved { position: fixed; left: 50%; bottom: max(20px, env(safe-area-inset-bottom)); z-index: 90; display: flex; align-items: center; gap: 10px; max-width: calc(100vw - 24px);
                padding: 8px 8px 8px 14px; transform: translateX(-50%); border: 1px solid rgb(245 158 11 / 0.55); border-radius: 14px; background: #fff; color: #18181b; box-shadow: 0 12px 34px rgb(0 0 0 / 0.3); font-size: 14px; font-weight: 600; }
            .dark .s-addon-unsaved { background: #18181b; color: #f4f4f5; }
            .s-addon-unsaved > svg { flex: none; width: 18px; height: 18px; fill: none; stroke: #f59e0b; stroke-width: 2; stroke-linecap: round; }
                        .s-addon-unsaved > button { padding: 6px 12px; border: 1px solid rgb(0 0 0 / 0.12); border-radius: 8px; background: transparent; color: inherit; font: inherit; cursor: pointer; }
            .dark .s-addon-unsaved > button { border-color: rgb(255 255 255 / 0.15); }
            .s-addon-unsaved > button.is-primary { border-color: transparent; background: var(--primary-600, #2563eb); color: #fff; }
        </style>
    @endonce
</div>
