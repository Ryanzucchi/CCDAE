import { featureCollection } from '@turf/helpers';
import {
    createMap,
    fitMapToFeatureCollection,
    maplibregl,
    martinTilejsonUrl,
    normalizeGeometry,
    parseJson,
    registerLivewireMap,
} from './maplibre/base-map';
import { MapLegendControl } from './maplibre/legend-control';

const SOURCE_ID = 'ccdae-traffic';
const MVT_SOURCE_ID = 'ccdae-traffic-mvt';
const DISTRICT_LAYER_ID = 'ccdae-traffic-districts';
const ROAD_LAYER_ID = 'ccdae-traffic-roads';
const FLOW_DIRECTION_LAYER_ID = 'ccdae-traffic-flow-direction';
let activeController = null;

const TRAFFIC_COLORS = {
    livre: '#22c55e',
    moderado: '#eab308',
    intenso: '#f97316',
    parado: '#ef4444',
};
const TRAFFIC_LEVELS = ['livre', 'moderado', 'intenso', 'parado'];
const FLOW_ARROW_IMAGE_ID = 'ccdae-traffic-flow-arrow';
const BIDIRECTIONAL_ARROW_IMAGE_ID = 'ccdae-traffic-flow-bidirectional';

function flowDirectionLabel(direction) {
    return {
        inicio_fim: 'Início → fim da via',
        fim_inicio: 'Fim → início da via',
        ambos: 'Ambos os sentidos',
    }[direction] ?? 'Ambos os sentidos';
}

function createFlowArrowImage(bidirectional = false) {
    const canvas = document.createElement('canvas');
    canvas.width = 48;
    canvas.height = 24;
    const context = canvas.getContext('2d');

    const draw = (color, width) => {
        context.strokeStyle = color;
        context.lineWidth = width;
        context.lineCap = 'round';
        context.lineJoin = 'round';
        context.beginPath();
        context.moveTo(bidirectional ? 8 : 4, 12);
        context.lineTo(bidirectional ? 40 : 42, 12);
        context.moveTo(33, 4);
        context.lineTo(43, 12);
        context.lineTo(33, 20);
        if (bidirectional) {
            context.moveTo(15, 4);
            context.lineTo(5, 12);
            context.lineTo(15, 20);
        }
        context.stroke();
    };

    draw('#111827', 7);
    draw('#ffffff', 3);

    return context.getImageData(0, 0, canvas.width, canvas.height);
}

function normalizeHistoryReading(reading) {
    if (!Array.isArray(reading)) return reading;
    return {
        roadId: reading[0],
        speed: reading[1],
        vehicles: reading[2],
        congestion: TRAFFIC_LEVELS[reading[3]] ?? 'livre',
        accidents: reading[4] ?? 0,
        works: reading[5] ?? 0,
        flooded: Boolean(reading[6]),
        dataOrigin: reading[7] ?? 'desconhecido',
        dataSource: reading[8] ?? null,
        confidence: reading[9] ?? null,
    };
}

function buildFeatures(payload) {
    const districtFeatures = (payload.distritos ?? []).flatMap((district) => {
        const geometry = normalizeGeometry(district.geojson);
        return geometry
            ? [{ type: 'Feature', properties: { kind: 'district', name: district.nome ?? 'Distrito' }, geometry }]
            : [];
    });

    const roadFeatures = (payload.vias ?? []).flatMap((road) => {
        const geometry = normalizeGeometry(road.geojson);
        if (!geometry) return [];

        const congestion = String(road.nivel_congestionamento ?? 'livre').toLowerCase();
        return [{
            type: 'Feature',
            properties: {
                kind: 'road',
                roadId: Number(road.id),
                name: String(road.nome ?? 'Via'),
                congestion,
                speed: road.velocidade_media ?? null,
                flowDirection: String(road.direcao_fluxo ?? 'ambos'),
                maintenanceImpact: String(road.impacto_manutencao ?? 'não informado'),
                color: TRAFFIC_COLORS[congestion] ?? TRAFFIC_COLORS.livre,
            },
            geometry,
        }];
    });

    return { all: featureCollection([...districtFeatures, ...roadFeatures]), roads: featureCollection(roadFeatures) };
}

function popupContent(properties) {
    const container = document.createElement('div');
    container.className = 'ccdae-traffic-popup';

    const title = document.createElement('strong');
    title.textContent = `Via: ${properties.name ?? 'Via'}`;
    container.appendChild(title);

    const rows = [
        ['Congestionamento', String(properties.congestion ?? 'livre').toUpperCase()],
        ['Velocidade média', properties.speed ? `${properties.speed} km/h` : 'Não informada'],
        ['Direção do fluxo', flowDirectionLabel(properties.flowDirection)],
        ['Impacto logístico', String(properties.maintenanceImpact ?? 'não informado').toUpperCase()],
        ['Volume na hora', properties.vehicles !== undefined && properties.vehicles !== null ? `${properties.vehicles} veículos` : 'Não informado'],
        ['Ocorrências', `${Number(properties.accidents ?? 0)} acidente(s), ${Number(properties.works ?? 0)} obra(s)${properties.flooded ? ', alagamento' : ''}`],
        ['Origem do dado', properties.dataOrigin === 'real' ? `Real — ${properties.dataSource || 'fonte externa'}` : (properties.dataOrigin === 'misto' ? `Misto — ${properties.dataSource || 'fonte real e estimativas'}` : 'Simulado — fallback CCDAE')],
    ];
    rows.forEach(([label, value]) => {
        const row = document.createElement('div');
        const labelElement = document.createElement('b');
        labelElement.textContent = `${label}: `;
        row.append(labelElement, document.createTextNode(value));
        container.appendChild(row);
    });

    return container;
}

class TrafficMapController {
    constructor(container) {
        this.container = container;
        this.loaded = false;
        this.pendingPayload = parseJson(container.dataset.payload, { vias: [], distritos: [] });
        this.districtId = container.dataset.districtId || null;
        this.martinEnabled = container.dataset.martinEnabled === 'true';
        this.martinBaseUrl = (container.dataset.martinTilejsonUrl || '/tiles').replace(/\/$/, '');
        this.onUpdate = this.onUpdate.bind(this);
        this.onRangeInput = this.onRangeInput.bind(this);
        this.togglePlayback = this.togglePlayback.bind(this);
        this.syncTimelineBubble = this.syncTimelineBubble.bind(this);
        this.historicalRoadIds = new Set();
        this.pendingHistory = [];
        this.timeline = [];
        this.frameIndex = 0;
        this.dataSource = 'real';
        this.compareEnabled = false;
        this.compareSource = 'chronos';
        this.lastSummary = null;
        this.playTimer = null;
        this.historyAnimationFrame = null;
        this.timelineRequest = 0;
        this.onSourceChange = this.onSourceChange.bind(this);
        document.addEventListener('change', this.onSourceChange);
        this.rangeElement = document.getElementById('traffic-timeline-range');
        this.playElement = document.getElementById('traffic-timeline-play');
        this.selectedElement = document.getElementById('traffic-timeline-selected');
        this.bubbleElement = document.getElementById('traffic-timeline-bubble');
        this.ticksElement = document.getElementById('traffic-timeline-ticks');
        this.map = createMap(container, { center: [-57.6806, -16.0722], zoom: 13 });
        this.map.addControl(new MapLegendControl({
            title: 'Condição das vias', subtitle: 'Velocidade média', badge: 'km/h',
            rows: [
                { color: TRAFFIC_COLORS.livre, label: 'Livre', value: '> 40' },
                { color: TRAFFIC_COLORS.moderado, label: 'Moderado', value: '20–40' },
                { color: TRAFFIC_COLORS.intenso, label: 'Intenso', value: '10–20' },
                { color: TRAFFIC_COLORS.parado, label: 'Parado', value: '< 10' },
                { color: '#94a3b8', label: '→ sentido único', value: '↔ mão dupla' },
            ],
        }), 'top-right');
        this.map.on('load', () => this.onLoad());
        window.addEventListener('update-transito-map', this.onUpdate);
        this.rangeElement?.addEventListener('input', this.onRangeInput);
        this.playElement?.addEventListener('click', this.togglePlayback);
        window.addEventListener('resize', this.syncTimelineBubble);
        this.loadTimeline(this.districtId);
    }

    onLoad() {
        this.map.addSource(SOURCE_ID, { type: 'geojson', data: featureCollection([]), promoteId: 'roadId' });
        this.map.addLayer({
            id: DISTRICT_LAYER_ID,
            type: 'line',
            source: SOURCE_ID,
            filter: ['==', ['get', 'kind'], 'district'],
            paint: {
                'line-color': '#6b7280',
                'line-width': 1.5,
                'line-dasharray': [3, 3],
                'line-opacity': 0.8,
            },
        });
        if (this.martinEnabled) {
            this.map.addSource(MVT_SOURCE_ID, {
                type: 'vector',
                url: martinTilejsonUrl(this.martinBaseUrl, 'vias'),
            });
        }

        const initialRoadFilter = this.roadFilter();
        this.map.addLayer({
            id: ROAD_LAYER_ID,
            type: 'line',
            source: this.martinEnabled ? MVT_SOURCE_ID : SOURCE_ID,
            ...(this.martinEnabled ? { 'source-layer': 'vias' } : {}),
            ...(initialRoadFilter ? { filter: initialRoadFilter } : {}),
            paint: {
                'line-color': ['coalesce', ['feature-state', 'historicalColor'], this.martinEnabled
                    ? ['let', 'level', ['downcase', ['to-string', ['coalesce', ['get', 'nivel_congestionamento'], '0']]],
                        ['match', ['var', 'level'],
                            'moderado', TRAFFIC_COLORS.moderado,
                            'intenso', TRAFFIC_COLORS.intenso,
                            'parado', TRAFFIC_COLORS.parado,
                            ['case',
                                ['>=', ['to-number', ['var', 'level'], 0], 80], TRAFFIC_COLORS.parado,
                                ['>=', ['to-number', ['var', 'level'], 0], 55], TRAFFIC_COLORS.intenso,
                                ['>=', ['to-number', ['var', 'level'], 0], 30], TRAFFIC_COLORS.moderado,
                                TRAFFIC_COLORS.livre]]]
                    : ['get', 'color']],
                'line-width': ['case', ['boolean', ['feature-state', 'hover'], false], 9, 6],
                'line-opacity': 0.9,
            },
        });
        this.map.addImage(FLOW_ARROW_IMAGE_ID, createFlowArrowImage(), { pixelRatio: 2 });
        this.map.addImage(BIDIRECTIONAL_ARROW_IMAGE_ID, createFlowArrowImage(true), { pixelRatio: 2 });
        this.map.addLayer({
            id: FLOW_DIRECTION_LAYER_ID,
            type: 'symbol',
            source: this.martinEnabled ? MVT_SOURCE_ID : SOURCE_ID,
            ...(this.martinEnabled ? { 'source-layer': 'vias' } : {}),
            ...(initialRoadFilter ? { filter: initialRoadFilter } : {}),
            layout: {
                'symbol-placement': 'line',
                'symbol-spacing': 85,
                'icon-image': ['match',
                    ['coalesce', ['get', this.martinEnabled ? 'direcao_fluxo' : 'flowDirection'], 'ambos'],
                    'ambos', BIDIRECTIONAL_ARROW_IMAGE_ID,
                    FLOW_ARROW_IMAGE_ID],
                'icon-rotate': ['case',
                    ['==', ['get', this.martinEnabled ? 'direcao_fluxo' : 'flowDirection'], 'fim_inicio'],
                    180,
                    0],
                'icon-size': 0.8,
                'icon-rotation-alignment': 'map',
                'icon-keep-upright': false,
                'icon-allow-overlap': true,
            },
        });

        let hoveredRoadId = null;
        this.map.on('mousemove', ROAD_LAYER_ID, (event) => {
            this.map.getCanvas().style.cursor = 'pointer';
            const id = event.features?.[0]?.id;
            if (hoveredRoadId !== null && hoveredRoadId !== id) {
                this.map.setFeatureState(this.featureStateTarget(hoveredRoadId), { hover: false });
            }
            if (id !== undefined) {
                hoveredRoadId = id;
                this.map.setFeatureState(this.featureStateTarget(id), { hover: true });
            }
        });
        this.map.on('mouseleave', ROAD_LAYER_ID, () => {
            this.map.getCanvas().style.cursor = '';
            if (hoveredRoadId !== null) {
                this.map.setFeatureState(this.featureStateTarget(hoveredRoadId), { hover: false });
                hoveredRoadId = null;
            }
        });
        this.map.on('click', ROAD_LAYER_ID, (event) => {
            const feature = event.features?.[0];
            if (!feature) return;
            new maplibregl.Popup({ maxWidth: '280px' })
                .setLngLat(event.lngLat)
                .setDOMContent(popupContent(this.popupProperties(feature.properties ?? {}, feature.state ?? {})))
                .addTo(this.map);
        });

        this.loaded = true;
        this.render(this.pendingPayload);
        this.applyHistory(this.pendingHistory);
        this.map.on('sourcedata', (event) => {
            if (event.sourceId === MVT_SOURCE_ID && event.isSourceLoaded && this.pendingHistory.length) {
                this.applyHistory(this.pendingHistory);
            }
        });
        this.map.resize();
    }

    onUpdate(event) {
        const payload = event.detail?.[0] ?? event.detail ?? { vias: [], distritos: [] };
        this.districtId = payload.distrito_id || null;
        if (this.loaded && this.martinEnabled) {
            this.map.setFilter(ROAD_LAYER_ID, this.roadFilter());
            this.map.setFilter(FLOW_DIRECTION_LAYER_ID, this.roadFilter());
        }
        this.render(payload);
        this.stopPlayback();
        this.loadTimeline(this.districtId);
    }

    async loadTimeline(districtId = null) {
        const requestId = ++this.timelineRequest;
        this.setTimelineStatus('Carregando...');
        if (this.rangeElement) this.rangeElement.disabled = true;
        if (this.playElement) this.playElement.disabled = true;

        try {
            const params = new URLSearchParams();
            if (districtId) params.set('distrito_id', String(districtId));
            params.set('source', this.dataSource || 'real');
            const response = await fetch(`/api/transito/timeline?${params.toString()}`, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            const payload = await response.json();
            if (requestId !== this.timelineRequest) return;
            this.renderSourceSummary(payload.summary);
            this.timeline = Array.isArray(payload.timeline) ? payload.timeline : [];
            this.frameIndex = Math.max(this.timeline.length - 1, 0);
            this.renderTimelineTicks();
            this.renderTimeline();
            this.publishFrame();
        } catch (error) {
            if (requestId !== this.timelineRequest) return;
            console.error('Erro ao carregar histórico de trânsito.', error);
            this.timeline = [];
            this.frameIndex = 0;
            this.pendingHistory = [];
            this.setTimelineStatus('Sem histórico');
            if (this.loaded) this.applyHistory([]);
        }
    }

    onSourceChange(event) {
        const id = event.target?.id;
        if (id !== 'traffic-source-a' && id !== 'traffic-source-b' && id !== 'traffic-compare-toggle') return;

        const selA = document.getElementById('traffic-source-a');
        const selB = document.getElementById('traffic-source-b');
        const chk = document.getElementById('traffic-compare-toggle');
        this.dataSource = selA?.value || 'real';
        this.compareEnabled = Boolean(chk?.checked);
        this.compareSource = selB?.value || 'chronos';
        if (selB) {
            selB.disabled = !this.compareEnabled;
            selB.style.opacity = this.compareEnabled ? '1' : '0.5';
        }

        if (id === 'traffic-source-a') {
            this.stopPlayback();
            this.loadTimeline(this.districtId);
        } else {
            this.renderSourceSummary(this.lastSummary);
        }
    }

    renderSourceSummary(summary) {
        this.lastSummary = summary;
        const el = document.getElementById('traffic-source-summary');
        if (!el || !summary) return;
        const labels = { real: 'Real (TomTom)', simulado: 'Simulado', chronos: 'Chronos' };
        const fmt = (obj) => (obj && obj.speed !== null && obj.speed !== undefined)
            ? `${obj.speed} km/h · ${obj.congestion ?? '-'}% cong.`
            : 'sem dados';
        const objA = summary[this.dataSource] || {};
        if (!this.compareEnabled) {
            el.textContent = `Exibindo ${labels[this.dataSource] || this.dataSource}: ${fmt(objA)}`;
            return;
        }
        const objB = summary[this.compareSource] || {};
        const dSpeed = (objA.speed !== null && objB.speed !== null)
            ? `${(objB.speed - objA.speed) >= 0 ? '+' : ''}${(objB.speed - objA.speed).toFixed(1)} km/h`
            : '—';
        const dCong = (objA.congestion !== null && objB.congestion !== null)
            ? `${(objB.congestion - objA.congestion) >= 0 ? '+' : ''}${(objB.congestion - objA.congestion).toFixed(1)}%`
            : '—';
        el.textContent = `${labels[this.dataSource]} (A): ${fmt(objA)} vs ${labels[this.compareSource]} (B): ${fmt(objB)} · Δ Vel.: ${dSpeed} · Δ Cong.: ${dCong}`;
    }

    onRangeInput(event) {
        this.stopPlayback();
        this.frameIndex = Number(event.target.value);
        this.renderTimeline();
        this.publishFrame();
    }

    publishFrame() {
        const frame = this.timeline[this.frameIndex] ?? null;
        this.pendingHistory = frame?.data ?? [];
        if (!this.loaded) return;
        if (this.historyAnimationFrame) window.cancelAnimationFrame(this.historyAnimationFrame);
        this.historyAnimationFrame = window.requestAnimationFrame(() => {
            this.historyAnimationFrame = null;
            this.applyHistory(this.pendingHistory);
        });
    }

    renderTimelineTicks() {
        if (!this.ticksElement) return;
        this.ticksElement.replaceChildren();
        this.timeline.forEach((frame, index) => {
            const tick = document.createElement('button');
            tick.type = 'button';
            tick.className = 'traffic-timeline-tick';
            tick.title = frame.label ?? `Leitura ${index + 1}`;
            tick.tabIndex = -1;
            tick.addEventListener('click', () => {
                this.stopPlayback();
                this.frameIndex = index;
                this.renderTimeline();
                this.publishFrame();
            });
            this.ticksElement.appendChild(tick);
        });
    }

    syncTimelineBubble() {
        if (!this.rangeElement || !this.bubbleElement) return;
        const maximum = Math.max(this.timeline.length - 1, 0);
        const progress = maximum ? this.frameIndex / maximum : 0;
        const thumbDiameter = 22;
        const thumbRadius = thumbDiameter / 2;
        const usableWidth = Math.max(0, this.rangeElement.clientWidth - thumbDiameter);
        this.bubbleElement.style.left = `${thumbRadius + usableWidth * progress}px`;
        this.bubbleElement.style.transform = 'translateX(-50%)';
        this.bubbleElement.textContent = this.timeline[this.frameIndex]?.label?.split(' ').at(-1) ?? '--:--';
    }

    renderTimeline() {
        const frame = this.timeline[this.frameIndex] ?? null;
        const maximum = Math.max(this.timeline.length - 1, 0);
        if (this.rangeElement) {
            this.rangeElement.max = String(maximum);
            this.rangeElement.value = String(this.frameIndex);
            this.rangeElement.disabled = this.timeline.length < 2;
            const progress = maximum ? (this.frameIndex / maximum) * 100 : 0;
            this.rangeElement.style.setProperty('--traffic-progress', `${progress}%`);
            this.rangeElement.setAttribute('aria-valuetext', frame?.label ?? 'Sem histórico');
            this.syncTimelineBubble();
        }
        this.ticksElement?.querySelectorAll('.traffic-timeline-tick').forEach((tick, index) => {
            tick.classList.toggle('active', index === this.frameIndex);
        });
        if (this.playElement) this.playElement.disabled = this.timeline.length < 2;
        this.setTimelineStatus(frame?.label ?? 'Sem histórico');
    }

    setTimelineStatus(value) {
        if (this.selectedElement) this.selectedElement.textContent = value;
    }

    togglePlayback() {
        if (this.playTimer) {
            this.stopPlayback();
            return;
        }
        if (this.timeline.length < 2) return;
        if (this.frameIndex >= this.timeline.length - 1) this.frameIndex = 0;
        if (this.playElement) this.playElement.textContent = 'Pausar';
        this.renderTimeline();
        this.publishFrame();
        this.playTimer = window.setInterval(() => {
            if (this.frameIndex >= this.timeline.length - 1) {
                this.stopPlayback();
                return;
            }
            this.frameIndex++;
            this.renderTimeline();
            this.publishFrame();
        }, 1200);
    }

    stopPlayback() {
        if (this.playTimer) window.clearInterval(this.playTimer);
        this.playTimer = null;
        if (this.playElement) this.playElement.textContent = 'Reproduzir';
    }

    applyHistory(readings) {
        const nextIds = new Set();
        readings.forEach((rawReading) => {
            const reading = normalizeHistoryReading(rawReading);
            const id = Number(reading.roadId);
            if (!Number.isFinite(id)) return;
            nextIds.add(id);
            this.map.setFeatureState(this.featureStateTarget(id), {
                historicalColor: TRAFFIC_COLORS[reading.congestion] ?? TRAFFIC_COLORS.livre,
                historicalCongestion: reading.congestion,
                historicalSpeed: reading.speed,
                vehicles: reading.vehicles,
                accidents: reading.accidents ?? 0,
                works: reading.works ?? 0,
                flooded: Boolean(reading.flooded),
            });
        });
        this.historicalRoadIds.forEach((id) => {
            if (!nextIds.has(id)) this.map.removeFeatureState(this.featureStateTarget(id));
        });
        this.historicalRoadIds = nextIds;
    }

    roadFilter() {
        if (!this.martinEnabled) return ['==', ['get', 'kind'], 'road'];
        return this.districtId
            ? ['==', ['to-number', ['get', 'distrito_id']], Number(this.districtId)]
            : null;
    }

    featureStateTarget(id) {
        return this.martinEnabled
            ? { source: MVT_SOURCE_ID, sourceLayer: 'vias', id }
            : { source: SOURCE_ID, id };
    }

    popupProperties(properties, state = {}) {
        const base = this.martinEnabled ? {
            name: properties.nome,
            congestion: properties.nivel_congestionamento,
            speed: properties.velocidade_media,
            flowDirection: properties.direcao_fluxo ?? 'ambos',
            maintenanceImpact: 'não informado',
        } : properties;
        return {
            ...base,
            congestion: state.historicalCongestion ?? base.congestion,
            speed: state.historicalSpeed ?? base.speed,
            vehicles: state.vehicles,
            accidents: state.accidents,
            works: state.works,
            flooded: state.flooded,
        };
    }

    render(payload) {
        this.pendingPayload = payload;
        if (!this.loaded) return;

        const data = buildFeatures(payload);
        const geojsonData = this.martinEnabled
            ? featureCollection(data.all.features.filter((feature) => feature.properties?.kind === 'district'))
            : data.all;
        this.map.getSource(SOURCE_ID).setData(geojsonData);
        if (!fitMapToFeatureCollection(this.map, data.roads, { padding: 50, maxZoom: 17 })) {
            this.map.easeTo({ center: [-57.6806, -16.0722], zoom: 13 });
        }
    }

    destroy() {
        window.removeEventListener('update-transito-map', this.onUpdate);
        this.rangeElement?.removeEventListener('input', this.onRangeInput);
        this.playElement?.removeEventListener('click', this.togglePlayback);
        window.removeEventListener('resize', this.syncTimelineBubble);
        this.stopPlayback();
        if (this.historyAnimationFrame) window.cancelAnimationFrame(this.historyAnimationFrame);
        this.map.remove();
    }
}

function initialize() {
    const container = document.getElementById('transito-map-container');
    if (!container) return;
    activeController?.destroy();
    activeController = new TrafficMapController(container);
}

registerLivewireMap(initialize, () => {
    activeController?.destroy();
    activeController = null;
});
