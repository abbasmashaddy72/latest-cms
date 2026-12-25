@props (['locations' => [], 'height' => 208])
<div
    x-data="{
    map: null, locations: {{ \Illuminate\Support\Js::from($locations) }}, observer: null,
    async init() {
        for (let attempt = 0; ! window.L && attempt < 100; attempt++) await new Promise(resolve => setTimeout(resolve, 50));
        if (! window.L) return;
        const points = this.locations.filter(location => Number.isFinite(Number(location.latitude)) && Number.isFinite(Number(location.longitude)) && Math.abs(Number(location.latitude)) <= 90 && Math.abs(Number(location.longitude)) <= 180);
        if (! points.length) return;
        this.map = L.map(this.$refs.map, { scrollWheelZoom: false });
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '&copy; OpenStreetMap contributors', maxZoom: 19 }).addTo(this.map);
        const bounds = [];
        points.forEach(location => {
            const point = [Number(location.latitude), Number(location.longitude)]; bounds.push(point);
            const label = document.createElement('span'); label.textContent = location.label || '';
            (location.type === 'original' ? L.circleMarker(point, { radius: 8 }) : L.marker(point)).addTo(this.map).bindPopup(label);
        });
        if (bounds.length > 1) this.map.fitBounds(bounds, { padding: [28, 28], maxZoom: 17 }); else this.map.setView(bounds[0], 17);
        this.observer = new ResizeObserver(() => this.map?.invalidateSize(false)); this.observer.observe(this.$refs.map);
    },
    destroy() { this.observer?.disconnect(); this.map?.remove(); this.map = null; }
}">
    <div x-ref="map" wire:ignore style="height: {{ max(100, min(1000, (int) $height)) }}px" class="w-full"></div>
</div>
