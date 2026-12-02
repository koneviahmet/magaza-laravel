/*
 * Ürün galerisi (Faz 19.9): masaüstünde üzerine gelince yakınlaştırma, tıklayınca tam ekran görüntüleyici.
 * Kütüphane yok. Klavye: ←/→ gezinme, Esc kapatma; dokunmatik: kaydırma. Hareket azaltma tercihine uyar.
 */
export default (images) => ({
    images,
    active: 0,
    open: false,
    zoom: false,
    origin: '50% 50%',
    touchX: null,
    opener: null, // yedek: ana görsel düğmesi bulunamazsa

    get canHoverZoom() {
        return window.matchMedia('(hover: hover) and (pointer: fine)').matches;
    },

    show(i) {
        this.active = (i + this.images.length) % this.images.length;
    },

    next() {
        this.show(this.active + 1);
    },

    prev() {
        this.show(this.active - 1);
    },

    move(e) {
        if (!this.canHoverZoom) return;
        const r = e.currentTarget.getBoundingClientRect();
        const x = ((e.clientX - r.left) / r.width) * 100;
        const y = ((e.clientY - r.top) / r.height) * 100;
        this.origin = `${Math.min(100, Math.max(0, x))}% ${Math.min(100, Math.max(0, y))}%`;
        this.zoom = true;
    },

    leave() {
        this.zoom = false;
    },

    openViewer(e) {
        if (this.images.length === 0) return;
        this.opener = e?.currentTarget ?? document.activeElement;
        this.open = true;
        this.zoom = false;
        document.documentElement.style.overflow = 'hidden';
        this.$nextTick(() => this.$refs.close?.focus());
    },

    closeViewer() {
        this.open = false;
        document.documentElement.style.overflow = '';
        // Görüntüleyicide gezinildiyse açan düğme gizlenmiştir: o an gösterilen görselin düğmesine dön.
        this.$nextTick(() => (this.$root.querySelectorAll('[data-gallery-main]')[this.active] ?? this.opener)?.focus?.());
    },

    key(e) {
        if (!this.open) return;
        if (e.key === 'Escape') this.closeViewer();
        else if (e.key === 'ArrowRight') this.next();
        else if (e.key === 'ArrowLeft') this.prev();
        else if (e.key === 'Tab') {
            // Odak görüntüleyicinin içinde kalır.
            const f = [...this.$refs.viewer.querySelectorAll('button')].filter((b) => b.offsetParent !== null);
            if (f.length === 0) return;
            const i = f.indexOf(document.activeElement);
            if (e.shiftKey && i <= 0) { e.preventDefault(); f[f.length - 1].focus(); }
            else if (!e.shiftKey && i === f.length - 1) { e.preventDefault(); f[0].focus(); }
        }
    },

    touchStart(e) {
        this.touchX = e.changedTouches[0].clientX;
    },

    touchEnd(e) {
        if (this.touchX === null) return;
        const dx = e.changedTouches[0].clientX - this.touchX;
        this.touchX = null;
        if (Math.abs(dx) > 50) dx < 0 ? this.next() : this.prev();
    },
});
