@php
    $statePath = $getStatePath();
    $defaultPosition = $getDefaultPosition();
    $defaultZoom = $getDefaultZoom();
    $selectedZoom = $getSelectedZoom();
    $height = $getHeight();
    $contextKey = $getContextKey();
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        x-data="{
            state: $wire.$entangle('{{ $statePath }}'),

            map: null,
            marker: null,
            mapReady: false,
            resizeObserver: null,
            resizeTimer: null,
            windowResizeListener: null,
            visibilityResizeTimer: null,

            search: '',
            results: [],
            searching: false,

            locating: false,
            permissionDenied: false,
            permissionMessage: null,

            contextKey: {{ \Illuminate\Support\Js::from($contextKey) }},
            requireGps: {{ \Illuminate\Support\Js::from($getRequiresGps()) }},

            hydrationListener: null,

            async init() {

                this.ensureState();

                /*
                 * Listen for persisted context location.
                 *
                 * The context control and map picker are sibling
                 * Alpine components, so either one may initialize first.
                 */
                this.hydrationListener = (event) => {
                    const contextId =
                        event.detail?.contextId;

                    const location =
                        event.detail?.location;

                    if (
                        this.contextKey !== null &&
                        this.contextKey !== undefined &&
                        String(contextId) !== String(this.contextKey)
                    ) {
                        return;
                    }

                    if (! this.hasLocationPayload(location)) {
                        return;
                    }

                    /*
                     * If our Filament state already contains the same
                     * coordinates there is nothing to hydrate.
                     */
                    if (
                        this.hasSelectedLocation() &&
                        this.locationsEqual(
                            this.state,
                            location,
                        )
                    ) {
                        return;
                    }

                    this.applyHydratedLocation(
                        location,
                    );
                };

                window.addEventListener(
                    {{ \Illuminate\Support\Js::from($getHydrationEvent()) }},
                    this.hydrationListener,
                );

                /*
                 * Restore browser-cached context state before Leaflet
                 * initialization or requesting a new GPS position.
                 */
                if (
                    this.requireGps &&
                    ! this.hasDetectedLocation()
                ) {
                    const cached =
                        this.cachedLocation();

                    if (this.hasLocationPayload(cached)) {

                        this.applyHydratedLocation(
                            cached,
                        );
                    }
                }

                await this.waitForLeaflet();

                this.initializeMap();
            },

            destroy() {
                if (this.hydrationListener) {
                    window.removeEventListener(
                        {{ \Illuminate\Support\Js::from($getHydrationEvent()) }},
                        this.hydrationListener,
                    );

                    this.hydrationListener =
                        null;
                }

                if (this.resizeObserver) {
                    this.resizeObserver.disconnect();
                    this.resizeObserver = null;
                }

                if (this.resizeTimer) {
                    clearTimeout(this.resizeTimer);
                    this.resizeTimer = null;
                }

                if (this.visibilityResizeTimer) {
                    clearInterval(this.visibilityResizeTimer);
                    this.visibilityResizeTimer = null;
                }

                if (this.windowResizeListener) {
                    window.removeEventListener(
                        'resize',
                        this.windowResizeListener,
                    );

                    this.windowResizeListener = null;
                }

                if (this.map) {
                    try {
                        this.map.off();
                        this.map.remove();
                    } catch (error) {
                    }

                    this.map =
                        null;

                    this.marker =
                        null;

                    this.mapReady =
                        false;
                }
            },

            async waitForLeaflet() {
                let attempts =
                    0;

                while (
                    typeof window.L === 'undefined' &&
                    attempts < 100
                ) {
                    await new Promise(
                        (resolve) =>
                            setTimeout(
                                resolve,
                                50,
                            ),
                    );

                    attempts++;
                }

                if (typeof window.L === 'undefined') {

                    return false;
                }

                return true;
            },

            ensureState() {
                if (
                    ! this.state ||
                    typeof this.state !== 'object' ||
                    Array.isArray(this.state)
                ) {
                    this.state = {};
                }

                this.state = {
                    latitude:
                        this.state.latitude ?? null,

                    longitude:
                        this.state.longitude ?? null,

                    accuracy:
                        this.state.accuracy ?? null,

                    formatted_address:
                        this.state.formatted_address ?? null,

                    location_source:
                        this.state.location_source ?? null,

                    current_latitude:
                        this.state.current_latitude ?? null,

                    current_longitude:
                        this.state.current_longitude ?? null,

                    current_accuracy:
                        this.state.current_accuracy ?? null,

                    location_was_moved:
                        Boolean(
                            this.state.location_was_moved ?? false,
                        ),

                    location_distance_meters:
                        this.state.location_distance_meters ?? 0,

                    location_adjustment_reason:
                        this.state.location_adjustment_reason ?? null,

                    detected_at:
                        this.state.detected_at ?? null,
                };
            },

            hasCoordinate(value) {
                return value !== null &&
                    value !== undefined &&
                    value !== '' &&
                    Number.isFinite(
                        Number(value),
                    );
            },

            hasSelectedLocation() {
                return this.hasCoordinate(
                    this.state?.latitude,
                ) && this.hasCoordinate(
                    this.state?.longitude,
                );
            },

            hasDetectedLocation() {
                return this.hasCoordinate(
                    this.state?.current_latitude,
                ) && this.hasCoordinate(
                    this.state?.current_longitude,
                );
            },

            hasLocationPayload(location) {
                return this.hasCoordinate(
                    location?.latitude,
                ) && this.hasCoordinate(
                    location?.longitude,
                );
            },

            normalizeCoordinate(value) {
                if (! this.hasCoordinate(value)) {
                    return null;
                }

                return Number(value);
            },

            locationsEqual(first, second) {
                if (
                    ! this.hasLocationPayload(first) ||
                    ! this.hasLocationPayload(second)
                ) {
                    return false;
                }

                return (
                    this.normalizeCoordinate(first.latitude) ===
                        this.normalizeCoordinate(second.latitude) &&
                    this.normalizeCoordinate(first.longitude) ===
                        this.normalizeCoordinate(second.longitude) &&
                    this.normalizeCoordinate(first.current_latitude) ===
                        this.normalizeCoordinate(second.current_latitude) &&
                    this.normalizeCoordinate(first.current_longitude) ===
                        this.normalizeCoordinate(second.current_longitude) &&
                    this.normalizeCoordinate(first.current_accuracy) ===
                        this.normalizeCoordinate(second.current_accuracy) &&
                    this.normalizeCoordinate(first.location_distance_meters) ===
                        this.normalizeCoordinate(second.location_distance_meters) &&
                    (first.location_adjustment_reason ?? null) ===
                        (second.location_adjustment_reason ?? null)
                );
            },

            storageKey() {
                if (
                    this.contextKey === null ||
                    this.contextKey === undefined
                ) {
                    return null;
                }

                return {{ \Illuminate\Support\Js::from($getCacheNamespace()) }} + '-' + this.contextKey;
            },

            cachedLocation() {
                const key =
                    this.storageKey();

                if (! key) {
                    return null;
                }

                try {
                    const value =
                        sessionStorage.getItem(
                            key,
                        );

                    if (! value) {
                        return null;
                    }

                    const location =
                        JSON.parse(value);

                    return this.hasLocationPayload(location)
                        ? location
                        : null;
                } catch (error) {

                    return null;
                }
            },

            cacheLocation(location) {
                const key =
                    this.storageKey();

                if (
                    ! key ||
                    ! this.hasLocationPayload(location)
                ) {
                    return;
                }

                try {
                    sessionStorage.setItem(
                        key,
                        JSON.stringify(location),
                    );
                } catch (error) {
                }
            },

            applyHydratedLocation(location) {
                if (! this.hasLocationPayload(location)) {
                    return false;
                }

                this.ensureState();

                this.state = {
                    ...this.state,
                    ...location,

                    latitude:
                        Number(location.latitude),

                    longitude:
                        Number(location.longitude),

                    current_latitude:
                        this.hasCoordinate(
                            location.current_latitude,
                        )
                            ? Number(
                                location.current_latitude,
                            )
                            : this.state.current_latitude,

                    current_longitude:
                        this.hasCoordinate(
                            location.current_longitude,
                        )
                            ? Number(
                                location.current_longitude,
                            )
                            : this.state.current_longitude,

                    current_accuracy:
                        this.hasCoordinate(
                            location.current_accuracy,
                        )
                            ? Number(
                                location.current_accuracy,
                            )
                            : this.state.current_accuracy,

                    accuracy:
                        this.hasCoordinate(
                            location.accuracy,
                        )
                            ? Number(
                                location.accuracy,
                            )
                            : (
                                this.hasCoordinate(
                                    location.current_accuracy,
                                )
                                    ? Number(
                                        location.current_accuracy,
                                    )
                                    : this.state.accuracy
                            ),

                    location_was_moved:
                        Boolean(
                            location.location_was_moved ??
                            this.state.location_was_moved ??
                            false,
                        ),

                    location_distance_meters:
                        Number(
                            location.location_distance_meters ??
                            this.state.location_distance_meters ??
                            0,
                        ),

                    location_adjustment_reason:
                        location.location_adjustment_reason ??
                        this.state.location_adjustment_reason ??
                        null,
                };

                if (this.state.formatted_address) {
                    this.search =
                        this.state.formatted_address;
                }

                this.cacheLocation(
                    this.state,
                );

                if (
                    this.map &&
                    this.hasSelectedLocation()
                ) {
                    this.setMarker(
                        this.state.latitude,
                        this.state.longitude,
                    );
                }

                return true;
            },

            invalidateMapSize() {
                if (! this.map) {
                    return;
                }

                this.map.invalidateSize({
                    animate: false,
                    pan: false,
                });
            },

            scheduleMapResize() {
                if (! this.map) {
                    return;
                }

                if (this.resizeTimer) {
                    clearTimeout(this.resizeTimer);
                }

                requestAnimationFrame(() => {
                    requestAnimationFrame(() => {
                        this.invalidateMapSize();
                    });
                });

                this.resizeTimer = setTimeout(() => {
                    this.invalidateMapSize();
                    this.resizeTimer = null;
                }, 300);
            },

            stabilizeMapSize() {
                if (! this.map) {
                    return;
                }

                if (this.visibilityResizeTimer) {
                    clearInterval(this.visibilityResizeTimer);
                }

                let attempts = 0;

                this.visibilityResizeTimer = setInterval(() => {
                    attempts++;

                    const element = this.$refs.map;

                    if (element) {
                        const rect = element.getBoundingClientRect();

                        if (rect.width > 0 && rect.height > 0) {
                            this.map.invalidateSize({
                                animate: false,
                                pan: false,
                            });

                            if (this.hasSelectedLocation()) {
                                this.map.setView(
                                    [
                                        Number(this.state.latitude),
                                        Number(this.state.longitude),
                                    ],
                                    {{ \Illuminate\Support\Js::from($selectedZoom) }},
                                    {
                                        animate: false,
                                    },
                                );
                            }
                        }
                    }

                    if (attempts >= 12) {
                        clearInterval(this.visibilityResizeTimer);
                        this.visibilityResizeTimer = null;
                    }
                }, 100);
            },

            observeMapSize() {
                if (! this.map || ! this.$refs.map) {
                    return;
                }

                if (typeof ResizeObserver !== 'undefined') {
                    this.resizeObserver = new ResizeObserver(() => {
                        this.scheduleMapResize();
                    });

                    this.resizeObserver.observe(this.$refs.map);

                    if (this.$refs.map.parentElement) {
                        this.resizeObserver.observe(
                            this.$refs.map.parentElement,
                        );
                    }
                }

                this.windowResizeListener = () => {
                    this.scheduleMapResize();
                };

                window.addEventListener(
                    'resize',
                    this.windowResizeListener,
                );

                this.scheduleMapResize();
                this.stabilizeMapSize();
            },

            async initializeMap() {
                if (
                    typeof window.L === 'undefined' ||
                    ! this.$refs.map
                ) {
                    return;
                }

                /*
                 * Alpine may be recreated while Livewire preserves the
                 * wire:ignore Leaflet DOM.
                 *
                 * GPS acquisition must not depend on whether Leaflet
                 * can be initialized again.
                 */
                if (this.$refs.map._leaflet_id) {

                    /*
                     * We can still restore/request the location even
                     * when this Alpine instance does not own the map.
                     */
                    if (! this.hasDetectedLocation()) {
                        const cached =
                            this.cachedLocation();

                        if (this.hasLocationPayload(cached)) {
                            this.applyHydratedLocation(
                                cached,
                            );
                        } else {
                            await this.useCurrentLocation();
                        }
                    } else {
                        this.cacheLocation(this.state);
                    }

                    return;
                }

                const defaultPosition =
                    {{ \Illuminate\Support\Js::from($defaultPosition) }};

                const defaultLatitude =
                    Number(
                        defaultPosition?.[0] ?? 20.5937,
                    );

                const defaultLongitude =
                    Number(
                        defaultPosition?.[1] ?? 78.9629,
                    );

                const hasSelectedLocation =
                    this.hasSelectedLocation();

                const hasDetectedLocation =
                    this.hasDetectedLocation();

                const initialLatitude =
                    hasSelectedLocation
                        ? Number(
                            this.state.latitude,
                        )
                        : defaultLatitude;

                const initialLongitude =
                    hasSelectedLocation
                        ? Number(
                            this.state.longitude,
                        )
                        : defaultLongitude;

                const initialZoom =
                    hasSelectedLocation
                        ? {{ \Illuminate\Support\Js::from($selectedZoom) }}
                        : {{ \Illuminate\Support\Js::from($defaultZoom) }};

                this.map =
                    L.map(
                        this.$refs.map,
                        {
                            zoomControl:
                                true,
                        },
                    ).setView(
                        [
                            initialLatitude,
                            initialLongitude,
                        ],
                        initialZoom,
                    );

                L.tileLayer(
                    'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',
                    {
                        maxZoom:
                            19,

                        attribution:
                            '&copy; OpenStreetMap contributors',
                    },
                ).addTo(
                    this.map,
                );

                this.map.on(
                    'click',
                    async (event) => {
                        await this.selectManualCoordinates(
                            event.latlng.lat,
                            event.latlng.lng,
                        );
                    },
                );

                this.mapReady =
                    true;

                this.observeMapSize();

                /*
                 * Existing form/cached state wins.
                 */
                if (hasSelectedLocation) {
                    this.setMarker(
                        initialLatitude,
                        initialLongitude,
                    );

                    if (hasDetectedLocation) {
                        if (! this.state.location_source) {
                            this.state = {
                                ...this.state,
                                location_source: {{ \Illuminate\Support\Js::from($getGpsSource()) }},
                            };
                        }

                        if (! this.state.formatted_address) {
                            const restoredAddress = await this.reverseGeocode(
                                initialLatitude,
                                initialLongitude,
                            );

                            if (restoredAddress) {
                                this.state = {
                                    ...this.state,
                                    formatted_address: restoredAddress,
                                };

                                this.search = restoredAddress;
                            }
                        }

                        /*
                         * This is already a saved/draft location. Do not
                         * dispatch it again during initialization because
                         * that creates an unnecessary Livewire request and
                         * can remount the action while Leaflet is sizing.
                         */
                        this.cacheLocation(this.state);
                        this.scheduleMapResize();
                        this.stabilizeMapSize();
                    }

                    return;
                }

                /*
                 * Context cache may have become available between
                 * init() and Leaflet initialization.
                 */
                const cached =
                    this.cachedLocation();

                if (this.hasLocationPayload(cached)) {
                    this.applyHydratedLocation(
                        cached,
                    );

                    if (this.hasSelectedLocation()) {
                        this.setMarker(
                            this.state.latitude,
                            this.state.longitude,
                        );
                    }

                    this.scheduleMapResize();
                    this.stabilizeMapSize();

                    return;
                }

                /*
                 * No existing state:
                 * automatically request current GPS.
                 */
                this.ensureState();

                if (this.hasDetectedLocation()) {
                    this.cacheLocation(this.state);
                    this.scheduleMapResize();

                    return;
                }

                const finalCachedLocation =
                    this.cachedLocation();

                if (this.hasLocationPayload(finalCachedLocation)) {
                    this.applyHydratedLocation(finalCachedLocation);
                    this.scheduleMapResize();

                    return;
                }

                if (this.requireGps) await this.useCurrentLocation();
            },

            setMarker(
                latitude,
                longitude,
            ) {
                if (
                    ! this.map ||
                    ! this.hasCoordinate(latitude) ||
                    ! this.hasCoordinate(longitude)
                ) {
                    return;
                }

                latitude =
                    Number(latitude);

                longitude =
                    Number(longitude);

                if (this.marker) {
                    this.marker.setLatLng(
                        [
                            latitude,
                            longitude,
                        ],
                    );
                } else {
                    this.marker =
                        L.marker(
                            [
                                latitude,
                                longitude,
                            ],
                            {
                                draggable:
                                    true,
                            },
                        ).addTo(
                            this.map,
                        );

                    this.marker.on(
                        'dragend',
                        async () => {
                            const position =
                                this.marker.getLatLng();

                            await this.selectManualCoordinates(
                                position.lat,
                                position.lng,
                            );
                        },
                    );
                }

                this.map.setView(
                    [
                        latitude,
                        longitude,
                    ],
                    {{ \Illuminate\Support\Js::from($selectedZoom) }},
                );
            },

            distanceMeters(
                lat1,
                lon1,
                lat2,
                lon2,
            ) {
                const earthRadius =
                    6371000;

                const toRadians =
                    (value) =>
                        value * Math.PI / 180;

                const latitudeDelta =
                    toRadians(
                        lat2 - lat1,
                    );

                const longitudeDelta =
                    toRadians(
                        lon2 - lon1,
                    );

                const calculation =
                    Math.sin(latitudeDelta / 2) ** 2 +
                    Math.cos(
                        toRadians(lat1),
                    ) *
                    Math.cos(
                        toRadians(lat2),
                    ) *
                    Math.sin(
                        longitudeDelta / 2,
                    ) ** 2;

                return 2 *
                    earthRadius *
                    Math.atan2(
                        Math.sqrt(calculation),
                        Math.sqrt(1 - calculation),
                    );
            },

            async reverseGeocode(
                latitude,
                longitude,
            ) {
                try {
                    const url =
                        new URL(
                            'https://nominatim.openstreetmap.org/reverse',
                        );

                    url.searchParams.set(
                        'format',
                        'jsonv2',
                    );

                    url.searchParams.set(
                        'lat',
                        latitude,
                    );

                    url.searchParams.set(
                        'lon',
                        longitude,
                    );

                    url.searchParams.set(
                        'addressdetails',
                        '1',
                    );

                    const response =
                        await fetch(
                            url.toString(),
                            {
                                headers: {
                                    Accept:
                                        'application/json',
                                },
                            },
                        );

                    if (! response.ok) {
                        return null;
                    }

                    const result =
                        await response.json();

                    return result?.display_name ??
                        null;
                } catch (error) {

                    return null;
                }
            },

            async searchLocation() {
                const query =
                    this.search.trim();

                if (query.length < 3) {
                    this.results =
                        [];

                    return;
                }

                this.searching =
                    true;

                this.results =
                    [];

                try {
                    const url =
                        new URL(
                            'https://nominatim.openstreetmap.org/search',
                        );

                    url.searchParams.set(
                        'format',
                        'jsonv2',
                    );

                    url.searchParams.set(
                        'q',
                        query,
                    );

                    url.searchParams.set(
                        'limit',
                        '5',
                    );

                    url.searchParams.set(
                        'addressdetails',
                        '1',
                    );

                    const response =
                        await fetch(
                            url.toString(),
                            {
                                headers: {
                                    Accept:
                                        'application/json',
                                },
                            },
                        );

                    if (! response.ok) {
                        return;
                    }

                    this.results =
                        await response.json();
                } catch (error) {
                } finally {
                    this.searching =
                        false;
                }
            },

            async selectSearchResult(result) {
                const latitude =
                    Number(
                        result.lat,
                    );

                const longitude =
                    Number(
                        result.lon,
                    );

                if (
                    ! Number.isFinite(latitude) ||
                    ! Number.isFinite(longitude)
                ) {
                    return;
                }

                /*
                 * For context usage, search cannot become a GPS
                 * bypass. Establish browser GPS first.
                 */
                if (
                    this.requireGps &&
                    ! this.hasDetectedLocation()
                ) {

                    const captured =
                        await this.useCurrentLocation();

                    if (
                        ! captured ||
                        ! this.hasDetectedLocation()
                    ) {
                        return;
                    }
                }

                this.search =
                    result.display_name ?? '';

                this.results =
                    [];

                await this.selectManualCoordinates(
                    latitude,
                    longitude,
                    result.display_name ?? null,
                );
                this.state = { ...this.state, location_source: {{ \Illuminate\Support\Js::from($getSearchSource()) }} };
            },

            async selectManualCoordinates(
                latitude,
                longitude,
                knownAddress = null,
            ) {
                this.ensureState();

                latitude =
                    Number(latitude);

                longitude =
                    Number(longitude);

                if (
                    ! Number.isFinite(latitude) ||
                    ! Number.isFinite(longitude)
                ) {
                    return;
                }

                /*
                 * A context marker may only be adjusted after
                 * actual browser GPS has been established.
                 */
                if (
                    this.requireGps &&
                    ! this.hasDetectedLocation()
                ) {

                    return;
                }

                const address =
                    knownAddress ??
                    await this.reverseGeocode(
                        latitude,
                        longitude,
                    );

                let distance =
                    0;

                let moved =
                    false;

                if (this.hasDetectedLocation()) {
                    distance =
                        this.distanceMeters(
                            Number(
                                this.state.current_latitude,
                            ),
                            Number(
                                this.state.current_longitude,
                            ),
                            latitude,
                            longitude,
                        );

                    distance =
                        Math.round(
                            distance * 100,
                        ) / 100;

                    moved =
                        distance > 0.5;
                }

                const accuracy =
                    Number(
                        this.state.current_accuracy ??
                        this.state.accuracy ??
                        0,
                    );

                this.state = {
                    ...this.state,

                    latitude,
                    longitude,

                    formatted_address:
                        address,

                    location_source:
                        {{ \Illuminate\Support\Js::from($getMapSource()) }},

                    location_was_moved:
                        moved,

                    location_distance_meters:
                        distance,

                    /*
                     * If the selected marker returns within the
                     * GPS accuracy radius, an old adjustment
                     * reason must not remain attached.
                     */
                    location_adjustment_reason:
                        distance > accuracy
                            ? this.state.location_adjustment_reason
                            : null,
                };

                this.search =
                    address ??
                    this.search;

                this.setMarker(
                    latitude,
                    longitude,
                );

                this.dispatchLocation();
            },

            async useCurrentLocation() {
                this.ensureState();

                if (! navigator.geolocation) {
                    this.permissionDenied =
                        true;

                    this.permissionMessage =
                        {{ \Illuminate\Support\Js::from(__('filament-infrastructure::labels.location.location.geolocation_not_supported')) }};

                    return false;
                }

                if (this.locating) {
                    return false;
                }

                this.locating =
                    true;

                this.permissionDenied =
                    false;

                this.permissionMessage =
                    null;

                return await new Promise(
                    (resolve) => {
                        navigator.geolocation.getCurrentPosition(
                            async (position) => {
                                try {
                                    const latitude =
                                        position.coords.latitude;

                                    const longitude =
                                        position.coords.longitude;

                                    const accuracy =
                                        position.coords.accuracy;

                                    const address =
                                        await this.reverseGeocode(
                                            latitude,
                                            longitude,
                                        );

                                    this.state = {
                                        ...this.state,

                                        latitude,
                                        longitude,
                                        accuracy,

                                        formatted_address:
                                            address,

                                        /*
                                         * LocationSourceEnum compatible.
                                         */
                                        location_source:
                                            {{ \Illuminate\Support\Js::from($getGpsSource()) }},

                                        /*
                                         * Original detected GPS.
                                         */
                                        current_latitude:
                                            latitude,

                                        current_longitude:
                                            longitude,

                                        current_accuracy:
                                            accuracy,

                                        location_was_moved:
                                            false,

                                        location_distance_meters:
                                            0,

                                        location_adjustment_reason:
                                            null,

                                        /*
                                         * Browser timestamp is
                                         * informational only.
                                         *
                                         * Backend persistence should
                                         * continue using now().
                                         */
                                        detected_at:
                                            new Date().toISOString(),
                                    };

                                    this.search =
                                        address ?? '';

                                    this.permissionDenied =
                                        false;

                                    this.permissionMessage =
                                        null;

                                    this.cacheLocation(
                                        this.state,
                                    );

                                    this.setMarker(
                                        latitude,
                                        longitude,
                                    );

                                    this.dispatchLocation();

                                    resolve(
                                        true,
                                    );
                                } catch (error) {

                                    this.permissionDenied =
                                        true;

                                    this.permissionMessage =
                                        {{ \Illuminate\Support\Js::from(__('filament-infrastructure::labels.location.unable_capture_location')) }};

                                    resolve(
                                        false,
                                    );
                                } finally {
                                    this.locating =
                                        false;
                                }
                            },

                            (error) => {
                                this.locating =
                                    false;

                                this.permissionDenied =
                                    true;

                                this.permissionMessage =
                                    error.code === 1
                                        ? {{ \Illuminate\Support\Js::from(__('filament-infrastructure::labels.location.location.permission_denied')) }}
                                        : {{ \Illuminate\Support\Js::from(__('filament-infrastructure::labels.location.unable_capture_location')) }};

                                resolve(
                                    false,
                                );
                            },

                            {
                                enableHighAccuracy:
                                    true,

                                timeout:
                                    15000,

                                maximumAge:
                                    0,
                            },
                        );
                    },
                );
            },

            dispatchLocation() {
                this.ensureState();

                /*
                 * Context workflow must always have original
                 * browser-detected coordinates.
                 */
                if (
                    this.requireGps &&
                    ! this.hasDetectedLocation()
                ) {

                    return;
                }

                if (! this.hasSelectedLocation()) {

                    return;
                }

                const location =
                    JSON.parse(
                        JSON.stringify(
                            this.state,
                        ),
                    );

                this.cacheLocation(
                    location,
                );

                window.dispatchEvent(
                    new CustomEvent(
                        {{ \Illuminate\Support\Js::from($getCapturedEvent()) }},
                        {
                            detail: {
                                contextId:
                                    this.contextKey,

                                location,
                            },
                        },
                    ),
                );
            },

            requiresReason() {
                if (
                    ! this.hasDetectedLocation() ||
                    ! this.hasSelectedLocation()
                ) {
                    return false;
                }

                const distance =
                    Number(
                        this.state?.location_distance_meters ?? 0,
                    );

                const accuracy =
                    Number(
                        this.state?.current_accuracy ??
                        this.state?.accuracy ??
                        0,
                    );

                return distance > accuracy;
            },

            clearLocation() {
                this.ensureState();

                /*
                 * For context context we intentionally keep the
                 * detected GPS. Clearing only resets the selected
                 * marker back to the detected location.
                 */
                if (
                    this.contextKey !== null &&
                    this.contextKey !== undefined &&
                    this.hasDetectedLocation()
                ) {
                    const latitude =
                        Number(
                            this.state.current_latitude,
                        );

                    const longitude =
                        Number(
                            this.state.current_longitude,
                        );

                    this.state = {
                        ...this.state,

                        latitude,
                        longitude,

                        accuracy:
                            this.state.current_accuracy,

                        location_source:
                            {{ \Illuminate\Support\Js::from($getGpsSource()) }},

                        location_was_moved:
                            false,

                        location_distance_meters:
                            0,

                        location_adjustment_reason:
                            null,
                    };

                    this.setMarker(
                        latitude,
                        longitude,
                    );

                    this.dispatchLocation();

                    return;
                }

                this.state = {
                    latitude:
                        null,

                    longitude:
                        null,

                    accuracy:
                        null,

                    formatted_address:
                        null,

                    location_source:
                        null,

                    current_latitude:
                        null,

                    current_longitude:
                        null,

                    current_accuracy:
                        null,

                    location_was_moved:
                        false,

                    location_distance_meters:
                        0,

                    location_adjustment_reason:
                        null,

                    detected_at:
                        null,
                };

                this.search =
                    '';

                this.results =
                    [];

                if (
                    this.marker &&
                    this.map
                ) {
                    this.map.removeLayer(
                        this.marker,
                    );

                    this.marker =
                        null;
                }

                const key =
                    this.storageKey();

                if (key) {
                    try {
                        sessionStorage.removeItem(
                            key,
                        );
                    } catch (error) {
                    }
                }
            },
        }"
        class="space-y-3">
        {{-- Location Search --}}
        <div class="relative">
            <div class="flex flex-col gap-2 sm:flex-row">
                <div class="relative flex-1">
                    <x-filament::input.wrapper>
                        <x-filament::input
                            type="text"
                            x-model="search"
                            x-on:keydown.enter.prevent="searchLocation()"
                            :placeholder="__('filament-infrastructure::labels.location.search_for_a_location')" />
                    </x-filament::input.wrapper>

                    <div x-show="searching" x-cloak class="pointer-events-none absolute inset-y-0 end-0 flex items-center pe-3">
                        <x-filament::loading-indicator class="h-5 w-5" />
                    </div>
                </div>

                <x-filament::button type="button" color="gray" icon="ri-search-line" x-on:click="searchLocation()" x-bind:disabled="searching">
                    {{ __('filament-infrastructure::labels.location.location.search') }}
                </x-filament::button>

                <x-filament::button type="button" color="primary" icon="ri-map-pin-user-line" x-on:click="useCurrentLocation()" x-bind:disabled="locating">
                    <span x-show="!locating">{{ __('filament-infrastructure::labels.location.current_location') }}</span>

                    <span x-show="locating" x-cloak>{{ __('filament-infrastructure::labels.location.locating') }}</span>
                </x-filament::button>
            </div>

            {{-- Search Results --}}
            <div
                x-show="results.length > 0"
                x-cloak
                x-on:click.outside="results = []"
                class="absolute z-[1001] mt-1 max-h-64 w-full overflow-y-auto rounded-xl bg-white shadow-lg ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <template x-for="result in results" :key="result.place_id">
                    <button
                        type="button"
                        x-on:click="selectSearchResult(result)"
                        class="block w-full border-b border-gray-100 px-4 py-3 text-start text-sm transition last:border-b-0 hover:bg-gray-50 dark:border-white/5 dark:hover:bg-white/5">
                        <div class="font-medium text-gray-950 dark:text-white" x-text="result.display_name"></div>
                    </button>
                </template>
            </div>
        </div>

        {{-- GPS Permission / Location Error --}}
        <div
            x-show="permissionDenied"
            x-cloak
            class="bg-warning-50 text-warning-700 ring-warning-600/20 dark:bg-warning-400/10 dark:text-warning-400 dark:ring-warning-400/20 rounded-xl p-4 text-sm ring-1">
            <div class="flex items-start gap-3">
                <x-filament::icon icon="heroicon-o-map-pin" class="mt-0.5 h-5 w-5 shrink-0" />

                <div class="min-w-0 flex-1">
                    <div class="font-medium" x-text="permissionMessage"></div>

                    <div class="mt-3">
                        <x-filament::button type="button" size="sm" color="warning" icon="heroicon-m-arrow-path" x-on:click="useCurrentLocation()" x-bind:disabled="locating">
                            <span x-show="!locating">{{ __('filament-infrastructure::labels.location.current_location') }}</span>

                            <span x-show="locating" x-cloak>{{ __('filament-infrastructure::labels.location.locating') }}</span>
                        </x-filament::button>
                    </div>
                </div>
            </div>
        </div>

        {{-- Map --}}
        <div wire:ignore class="relative overflow-hidden rounded-xl ring-1 ring-gray-950/10 dark:ring-white/10">
            <div x-ref="map" style="height: {{ $height }}px;" class="w-full"></div>
        </div>

        {{-- Location Details --}}
        <div x-show="hasSelectedLocation()" x-cloak class="space-y-3 rounded-xl bg-gray-50 p-4 text-sm ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10">
            <div x-show="state?.formatted_address" class="flex items-start gap-2">
                <x-filament::icon icon="heroicon-o-map-pin" class="mt-0.5 h-5 w-5 shrink-0 text-gray-400" />

                <div class="min-w-0 break-words text-gray-700 dark:text-gray-300" x-text="state?.formatted_address"></div>
            </div>

            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <div>
                    <div class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('filament-infrastructure::labels.location.location.latitude') }}</div>

                    <div class="mt-1 font-medium text-gray-950 dark:text-white" x-text="hasCoordinate(state?.latitude) ? Number(state.latitude).toFixed(7) : '-'"></div>
                </div>

                <div>
                    <div class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('filament-infrastructure::labels.location.location.longitude') }}</div>

                    <div class="mt-1 font-medium text-gray-950 dark:text-white" x-text="hasCoordinate(state?.longitude) ? Number(state.longitude).toFixed(7) : '-'"></div>
                </div>

                <div>
                    <div class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('filament-infrastructure::labels.location.location.accuracy') }}</div>

                    <div class="mt-1 font-medium text-gray-950 dark:text-white">
                        <span x-text="hasCoordinate(state?.current_accuracy ?? state?.accuracy) ? Math.round(Number(state?.current_accuracy ?? state?.accuracy)) : '-'"></span>

                        <span x-show="hasCoordinate(state?.current_accuracy ?? state?.accuracy)">m</span>
                    </div>
                </div>

                <div>
                    <div class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('filament-infrastructure::labels.location.location.source') }}</div>

                    <div class="mt-1 font-medium text-gray-950 dark:text-white">
                        <span
                            x-show="state?.location_source === {{ \Illuminate\Support\Js::from($getGpsSource()) }}">{{ __('filament-infrastructure::labels.location.location.current_location') }}</span>

                        <span
                            x-show="state?.location_source !== {{ \Illuminate\Support\Js::from($getGpsSource()) }}">{{ __('filament-infrastructure::labels.location.location.manually_selected') }}</span>
                    </div>
                </div>
            </div>

            {{-- Marker Movement --}}
            <div
                x-show="state?.location_was_moved"
                x-cloak
                class="bg-warning-50 text-warning-700 ring-warning-600/20 dark:bg-warning-400/10 dark:text-warning-400 dark:ring-warning-400/20 rounded-lg px-3 py-2 ring-1">
                <div class="flex items-start gap-2">
                    <x-filament::icon icon="heroicon-o-arrows-pointing-out" class="mt-0.5 h-5 w-5 shrink-0" />

                    <div>
                        <div class="font-medium">{{ __('filament-infrastructure::labels.location.location.marker_moved') }}</div>

                        <div class="mt-1 text-xs">
                            <span x-text="Number(state?.location_distance_meters ?? 0).toFixed(2)"></span>
                            m
                        </div>
                    </div>
                </div>
            </div>

            {{-- Adjustment Reason --}}
            <div x-show="requiresReason()" x-cloak class="space-y-2">
                <label class="text-sm font-medium text-gray-950 dark:text-white">
                    {{ $getAdjustmentReasonLabel() }}

                    <span class="text-danger-600">*</span>
                </label>

                <textarea
                    x-bind:value="state?.location_adjustment_reason ?? ''"
                    x-on:input.debounce.300ms="
                        ensureState();
                        state.location_adjustment_reason = $event.target.value;
                        dispatchLocation();
                    "
                    x-bind:required="requiresReason()"
                    x-bind:disabled="!requiresReason()"
                    rows="3"
                    class="focus:border-primary-500 focus:ring-primary-500 dark:focus:border-primary-500 block w-full rounded-lg border-gray-300 shadow-sm transition duration-75 outline-none focus:ring-1 disabled:opacity-70 dark:border-white/10 dark:bg-white/5 dark:text-white"></textarea>
            </div>
        </div>
    </div>
</x-dynamic-component>
