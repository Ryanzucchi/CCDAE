<x-filament-panels::page>
    <style>
        .aa-wrap { display: flex; flex-direction: column; gap: 16px; color: #f4f4f5; }
        .aa-toolbar { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 12px; background: #18181b; border: 1px solid rgba(255, 255, 255, 0.08); border-radius: 14px; padding: 14px 16px; }
        .aa-tools-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; background: #18181b; border: 1px solid rgba(255, 255, 255, 0.08); border-radius: 12px; padding: 10px 14px; }
        .aa-tool-group { display: inline-flex; flex-wrap: wrap; gap: 4px; background: #09090b; padding: 4px; border-radius: 10px; border: 1px solid rgba(255, 255, 255, 0.08); }
        .aa-tool-btn { padding: 7px 12px; border-radius: 7px; border: none; background: transparent; color: #a1a1aa; font-size: 12px; font-weight: 600; cursor: pointer; }
        .aa-tool-btn:hover { color: #fff; background: rgba(255, 255, 255, 0.05); }
        .aa-tool-btn-active { background: #8b5cf6 !important; color: #fff !important; }
        .aa-main { display: grid; grid-template-columns: minmax(0, 1.65fr) minmax(330px, 1fr); gap: 16px; align-items: start; }
        @media (max-width: 1080px) { .aa-main { grid-template-columns: 1fr; } }
        .aa-stage-card { background: #18181b; border: 1px solid rgba(255, 255, 255, 0.08); border-radius: 14px; padding: 12px; }
        .aa-stage-scroll { overflow: auto; max-height: 700px; border-radius: 10px; background: #09090b; border: 1px solid rgba(255, 255, 255, 0.08); }
        .aa-stage { position: relative; user-select: none; }
        .aa-stage img { display: block; width: 100%; height: auto; pointer-events: none; }
        .aa-canvas { position: absolute; top: 0; left: 0; width: 100%; height: 100%; cursor: crosshair; touch-action: none; }
        .aa-panel { display: flex; flex-direction: column; gap: 14px; }
        .aa-card { background: #18181b; border: 1px solid rgba(255, 255, 255, 0.08); border-radius: 14px; padding: 15px; }
        .aa-label { display: block; font-size: 12px; color: #a1a1aa; margin-bottom: 5px; font-weight: 500; }
        .aa-input { width: 100%; padding: 8px 10px; border-radius: 9px; border: 1px solid rgba(255, 255, 255, 0.14); background: #09090b; color: #f4f4f5; font-size: 13px; box-sizing: border-box; }
        .aa-btn { display: inline-flex; align-items: center; gap: 6px; padding: 7px 12px; border-radius: 8px; border: 1px solid transparent; font-size: 12px; font-weight: 600; cursor: pointer; text-decoration: none; }
        .aa-btn-primary { background: #8b5cf6; color: #fff; }
        .aa-btn-green { background: #10b981; color: #052e16; }
        .aa-btn-red { background: rgba(244, 63, 94, 0.16); color: #fda4af; border-color: rgba(244, 63, 94, 0.35); }
        .aa-btn-ghost { background: #27272a; color: #f4f4f5; border-color: rgba(255, 255, 255, 0.12); }
        .aa-presets { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 10px; }
        .aa-chip { padding: 4px 10px; border-radius: 999px; font-size: 11px; font-weight: 600; border: 1px solid rgba(255, 255, 255, 0.14); background: #27272a; color: #e4e4e7; cursor: pointer; }
        .aa-chip-active { border-color: #fff; color: #fff; }
        .aa-layer-list { display: flex; flex-direction: column; gap: 8px; max-height: 260px; overflow-y: auto; }
        .aa-layer-item { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 8px 10px; border-radius: 9px; background: #09090b; border: 1px solid rgba(255, 255, 255, 0.08); cursor: pointer; font-size: 12px; }
        .aa-layer-item-active { border-color: #8b5cf6; background: rgba(139, 92, 246, 0.14); }
        .aa-elev-chart { position: relative; height: 145px; background: #09090b; border: 1px solid rgba(255, 255, 255, 0.08); border-radius: 10px; padding: 8px; display: flex; align-items: flex-end; gap: 10px; overflow-x: auto; }
        .aa-elev-col { display: flex; flex-direction: column; align-items: center; min-width: 72px; height: 100%; justify-content: flex-end; position: relative; }
        .aa-elev-bar { width: 44px; border-radius: 4px; position: absolute; display: flex; align-items: center; justify-content: center; font-size: 10px; font-weight: 700; color: #fff; text-shadow: 0 1px 2px #000; }
        .aa-feedback { padding: 9px 12px; border-radius: 9px; background: rgba(16, 185, 129, 0.15); border: 1px solid rgba(16, 185, 129, 0.35); color: #6ee7b7; font-size: 12px; }
    </style>

    <div
        x-data="areaAnnotatorApp()"
        x-init="init()"
        @keydown.window.escape="cancelDraft()"
        @keydown.window.backspace="undoDraftPoint($event)"
        @keydown.window.enter="if ((tool === 'polygon' && draftPoints.length >= 3) || (tool === 'line' && draftPoints.length >= 2)) finishPolyDraft()"
        class="aa-wrap"
    >
        <!-- Top Selector Toolbar -->
        <div class="aa-toolbar">
            <div style="flex:1;min-width:210px;">
                <label class="aa-label">Coleção</label>
                <select x-model="selectedCollection" @change="loadCaptures()" class="aa-input">
                    <template x-for="c in collections" :key="c.id">
                        <option :value="c.id" x-text="c.name + ' (' + c.completed_captures + ' fotos)'"></option>
                    </template>
                </select>
            </div>
            <div style="flex:1;min-width:240px;">
                <label class="aa-label">Foto Capturada</label>
                <select x-model="selectedCaptureId" @change="loadAnnotations()" class="aa-input">
                    <template x-for="cap in captures" :key="cap.id">
                        <option :value="cap.id" x-text="cap.angle_name + ' (' + cap.heading + '°) • ' + cap.latitude.toFixed(5) + ', ' + cap.longitude.toFixed(5)"></option>
                    </template>
                </select>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
                <a
                    x-show="selectedCollection"
                    :href="'/ia/geocollector-api/collections/' + selectedCollection + '/annotations/export'"
                    target="_blank"
                    class="aa-btn aa-btn-ghost"
                >Exportar Dataset JSON</a>
                <a href="/ia/geocollector" class="aa-btn aa-btn-ghost">Voltar ao GeoCollector</a>
            </div>
        </div>

        <!-- Drawing Tools & Zoom Bar -->
        <div class="aa-tools-bar">
            <div style="display:flex;flex-wrap:wrap;align-items:center;gap:10px;">
                <div class="aa-tool-group">
                    <button @click="setTool('polygon')" class="aa-tool-btn" :class="tool === 'polygon' ? 'aa-tool-btn-active' : ''">Polígono (Ponto a Ponto)</button>
                    <button @click="setTool('rect')" class="aa-tool-btn" :class="tool === 'rect' ? 'aa-tool-btn-active' : ''">Retângulo</button>
                    <button @click="setTool('line')" class="aa-tool-btn" :class="tool === 'line' ? 'aa-tool-btn-active' : ''">Linha / Altura</button>
                    <button @click="setTool('point')" class="aa-tool-btn" :class="tool === 'point' ? 'aa-tool-btn-active' : ''">Ponto</button>
                    <button @click="setTool('select')" class="aa-tool-btn" :class="tool === 'select' ? 'aa-tool-btn-active' : ''">Selecionar / Mover Vértice</button>
                </div>

                <template x-if="draftPoints.length > 0">
                    <div style="display:flex;gap:6px;align-items:center;">
                        <span style="font-size:12px;color:#c4b5fd;" x-text="draftPoints.length + ' ponto(s)'"></span>
                        <button
                            x-show="(tool === 'polygon' && draftPoints.length >= 3) || (tool === 'line' && draftPoints.length >= 2)"
                            @click="finishPolyDraft()"
                            class="aa-btn aa-btn-green"
                        >Fechar & Salvar (Enter)</button>
                        <button @click="draftPoints.pop(); redraw();" class="aa-btn aa-btn-ghost">Desfazer Ponto</button>
                        <button @click="cancelDraft()" class="aa-btn aa-btn-red">Cancelar (Esc)</button>
                    </div>
                </template>
            </div>

            <div class="aa-tool-group">
                <template x-for="z in [1, 1.5, 2, 3]" :key="z">
                    <button @click="setZoom(z)" class="aa-tool-btn" :class="zoom === z ? 'aa-tool-btn-active' : ''" x-text="(z * 100) + '%'"></button>
                </template>
            </div>
        </div>

        <template x-if="feedback">
            <div class="aa-feedback" x-text="feedback"></div>
        </template>

        <div class="aa-main">
            <!-- Left: Interactive HiDPI Canvas over Image -->
            <div class="aa-stage-card">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;font-size:12px;color:#a1a1aa;flex-wrap:wrap;gap:6px;">
                    <span x-text="toolHint()"></span>
                    <span x-show="currentCapture()" x-text="currentCapture() ? ('Coord: ' + currentCapture().latitude.toFixed(6) + ', ' + currentCapture().longitude.toFixed(6) + ' • FOV ' + (currentCapture().fov || 90) + '°' + (currentCapture().image_date ? ' • ' + currentCapture().image_date : '')) : ''"></span>
                </div>

                <div class="aa-stage-scroll">
                    <div x-ref="stage" class="aa-stage" :style="'width:' + (zoom * 100) + '%;'">
                        <template x-if="selectedCaptureId">
                            <img
                                x-ref="img"
                                :src="'/ia/geocollector-api/captures/' + selectedCaptureId + '/image'"
                                alt="Captura"
                                @load="redraw()"
                            />
                        </template>
                        <template x-if="!selectedCaptureId">
                            <div style="height:420px;display:grid;place-items:center;color:#71717a;font-size:13px;">Selecione uma coleção com capturas para começar a demarcar.</div>
                        </template>

                        <canvas
                            x-ref="canvas"
                            class="aa-canvas"
                            :style="'cursor:' + (tool === 'select' ? 'default' : 'crosshair')"
                            @mousedown.prevent="onCanvasMouseDown($event)"
                            @mousemove="onCanvasMouseMove($event)"
                            @mouseup="onCanvasMouseUp($event)"
                            @mouseleave="cursorPt = null; redraw();"
                            @dblclick.prevent="if ((tool === 'polygon' && draftPoints.length >= 3) || (tool === 'line' && draftPoints.length >= 2)) finishPolyDraft()"
                        ></canvas>
                    </div>
                </div>
            </div>

            <!-- Right Sidebar -->
            <div class="aa-panel">
                <div class="aa-card">
                    <div style="font-size:13px;font-weight:700;margin-bottom:8px;">Classe & Altura da Próxima Marcação</div>
                    <div class="aa-presets">
                        <template x-for="p in presets" :key="p.label">
                            <button
                                @click="applyPreset(p)"
                                class="aa-chip"
                                :class="newLabel === p.label ? 'aa-chip-active' : ''"
                                :style="newLabel === p.label ? ('background:' + p.color) : ''"
                                x-text="p.label + ' (Z' + p.layer_z + ')'"
                            ></button>
                        </template>
                    </div>
                    <div style="display:grid;grid-template-columns:1fr 64px;gap:8px;margin-bottom:8px;">
                        <div>
                            <label class="aa-label">Nome (ex: lote, janela, quadro_energia)</label>
                            <input type="text" x-model="newLabel" class="aa-input" />
                        </div>
                        <div>
                            <label class="aa-label">Cor</label>
                            <input type="color" x-model="newColor" @input="redraw()" class="aa-input" style="height:36px;padding:2px;" />
                        </div>
                    </div>
                    <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px;">
                        <div><label class="aa-label">Camada (Z)</label><input type="number" min="0" x-model.number="newLayerZ" class="aa-input" /></div>
                        <div><label class="aa-label">Base (m)</label><input type="number" step="0.1" x-model.number="newBaseElevation" class="aa-input" /></div>
                        <div><label class="aa-label">Altura (m)</label><input type="number" step="0.1" min="0" x-model.number="newHeightMeters" class="aa-input" /></div>
                    </div>
                </div>

                <!-- Selected Area Inspector -->
                <template x-if="selectedAnnotation()">
                    <div class="aa-card" style="border-color:#8b5cf6;">
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                            <strong style="font-size:13px;">Editar Área Selecionada (<span x-text="selectedAnnotation().shape_type"></span>)</strong>
                            <div style="display:flex;gap:4px;">
                                <button @click="bumpLayer(selectedAnnotation(), 1)" class="aa-btn aa-btn-ghost" title="Trazer para frente">+Z</button>
                                <button @click="bumpLayer(selectedAnnotation(), -1)" class="aa-btn aa-btn-ghost" title="Enviar para trás">-Z</button>
                            </div>
                        </div>
                        <div style="display:grid;grid-template-columns:1fr 64px;gap:8px;margin-bottom:8px;">
                            <div><label class="aa-label">Nome</label><input type="text" x-model="editForm.label" class="aa-input" /></div>
                            <div><label class="aa-label">Cor</label><input type="color" x-model="editForm.color" class="aa-input" style="height:36px;padding:2px;" /></div>
                        </div>
                        <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px;margin-bottom:8px;">
                            <div><label class="aa-label">Camada (Z)</label><input type="number" min="0" x-model.number="editForm.layer_z" class="aa-input" /></div>
                            <div><label class="aa-label">Base (m)</label><input type="number" step="0.1" x-model.number="editForm.base_elevation_meters" class="aa-input" /></div>
                            <div><label class="aa-label">Altura (m)</label><input type="number" step="0.1" min="0" x-model.number="editForm.height_meters" class="aa-input" /></div>
                        </div>
                        <div style="margin-bottom:10px;">
                            <label class="aa-label">Observações</label>
                            <input type="text" x-model="editForm.notes" placeholder="Ex: quadro de energia na lateral esquerda" class="aa-input" />
                        </div>
                        <div style="display:flex;gap:8px;">
                            <button @click="saveSelected()" class="aa-btn aa-btn-primary">Salvar Alterações</button>
                            <button @click="deleteSelected()" class="aa-btn aa-btn-red">Excluir</button>
                        </div>
                    </div>
                </template>

                <!-- Layers List -->
                <div class="aa-card">
                    <div style="font-size:13px;font-weight:700;margin-bottom:8px;" x-text="'Camadas & Demarcações (' + annotations.length + ')'"></div>
                    <template x-if="annotations.length === 0">
                        <p style="font-size:12px;color:#a1a1aa;margin:0;">Nenhuma marcação ainda. Clique ponto a ponto sobre a imagem para traçar um polígono.</p>
                    </template>
                    <div class="aa-layer-list">
                        <template x-for="ann in sortedAnnotations().slice().reverse()" :key="'list-' + ann.id">
                            <div
                                class="aa-layer-item"
                                :class="selectedAnnotationId === ann.id ? 'aa-layer-item-active' : ''"
                                @click="selectAnnotation(ann)"
                            >
                                <div style="display:flex;align-items:center;gap:8px;">
                                    <span :style="'width:10px;height:10px;border-radius:3px;display:inline-block;background:' + ann.color"></span>
                                    <div>
                                        <strong x-text="ann.label"></strong>
                                        <span style="color:#a1a1aa;" x-text="' [' + (ann.shape_type || 'polygon') + '] • Z' + ann.layer_z"></span>
                                        <div style="font-size:11px;color:#a1a1aa;" x-text="'Base ' + ann.base_elevation_meters + 'm → Topo ' + (ann.base_elevation_meters + ann.height_meters).toFixed(1) + 'm (h=' + ann.height_meters + 'm)'"></div>
                                    </div>
                                </div>
                                <div style="display:flex;gap:4px;">
                                    <button @click.stop="bumpLayer(ann, 1)" class="aa-btn aa-btn-ghost" style="padding:2px 6px;">↑</button>
                                    <button @click.stop="bumpLayer(ann, -1)" class="aa-btn aa-btn-ghost" style="padding:2px 6px;">↓</button>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- Vertical Height Profile -->
                <div class="aa-card">
                    <div style="font-size:13px;font-weight:700;margin-bottom:8px;">Perfil Vertical de Alturas (m)</div>
                    <div class="aa-elev-chart">
                        <template x-for="ann in sortedAnnotations()" :key="'elev-' + ann.id">
                            <div class="aa-elev-col" @click="selectAnnotation(ann)" style="cursor:pointer;">
                                <div class="aa-elev-bar" :style="elevBarStyle(ann)" x-text="ann.height_meters + 'm'"></div>
                                <span style="font-size:10px;color:#e4e4e7;margin-top:4px;z-index:2;" x-text="ann.label"></span>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        function areaAnnotatorApp() {
            const API = '/ia/geocollector-api';
            const CSRF = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

            return {
                collections: [],
                captures: [],
                annotations: [],
                selectedCollection: '',
                selectedCaptureId: '',
                selectedAnnotationId: '',
                feedback: '',
                tool: 'polygon',
                zoom: 1,
                presets: [
                    { label: 'lote', color: '#8b5cf6', layer_z: 1, base: 0.0, height: 8.0, tool: 'polygon' },
                    { label: 'fachada', color: '#3b82f6', layer_z: 2, base: 0.0, height: 6.0, tool: 'polygon' },
                    { label: 'telhado', color: '#f97316', layer_z: 2, base: 6.0, height: 2.0, tool: 'polygon' },
                    { label: 'muro', color: '#eab308', layer_z: 3, base: 0.0, height: 2.2, tool: 'polygon' },
                    { label: 'porta', color: '#10b981', layer_z: 4, base: 0.0, height: 2.1, tool: 'polygon' },
                    { label: 'janela', color: '#38bdf8', layer_z: 5, base: 1.4, height: 1.2, tool: 'polygon' },
                    { label: 'quadro_energia', color: '#ef4444', layer_z: 6, base: 1.3, height: 0.6, tool: 'rect' },
                    { label: 'poste', color: '#ec4899', layer_z: 6, base: 0.0, height: 9.0, tool: 'line' },
                ],
                newLabel: 'lote',
                newColor: '#8b5cf6',
                newLayerZ: 1,
                newBaseElevation: 0.0,
                newHeightMeters: 8.0,
                draftPoints: [],
                cursorPt: null,
                drawingRect: false,
                rectStart: null,
                draftRect: null,
                draggingVertex: null,
                editForm: { label: '', color: '#38bdf8', layer_z: 1, base_elevation_meters: 0, height_meters: 1, notes: '' },

                async init() {
                    window.addEventListener('resize', () => this.redraw());
                    const params = new URLSearchParams(window.location.search);
                    const queryCapture = params.get('capture');
                    const cData = await fetch(`${API}/collections`).then(r => r.json());
                    this.collections = cData.items || [];

                    if (queryCapture) {
                        try {
                            const cap = await fetch(`${API}/captures/${queryCapture}`).then(r => r.json());
                            if (cap.collection_id) {
                                this.selectedCollection = cap.collection_id;
                                await this.loadCaptures(queryCapture);
                                return;
                            }
                        } catch (e) {}
                    }

                    const withCaps = this.collections.find(x => x.completed_captures > 0) || this.collections[0];
                    if (withCaps) {
                        this.selectedCollection = withCaps.id;
                        await this.loadCaptures();
                    }
                },

                setTool(t) {
                    this.tool = t;
                    this.cancelDraft();
                },

                setZoom(z) {
                    this.zoom = z;
                    this.$nextTick(() => this.redraw());
                },

                toolHint() {
                    if (this.tool === 'polygon') return 'Polígono: clique ponto a ponto sobre a foto. Clique no 1º ponto verde, dê duplo clique ou aperte Enter para fechar.';
                    if (this.tool === 'rect') return 'Retângulo: clique e arraste sobre a imagem.';
                    if (this.tool === 'line') return 'Linha: clique 2 ou mais pontos e dê duplo clique ou aperte Enter para salvar.';
                    if (this.tool === 'point') return 'Ponto: clique em um local exato para marcar (ex: quadro de energia, medidor).';
                    return 'Selecionar: clique em uma forma para editar e arraste os círculos brancos para mover vértices.';
                },

                async loadCaptures(preferredCaptureId = null) {
                    if (!this.selectedCollection) return;
                    const d = await fetch(`${API}/collections/${this.selectedCollection}/captures?per_page=100`).then(r => r.json());
                    this.captures = d.items || [];
                    this.selectedCaptureId = preferredCaptureId || (this.captures[0]?.id || '');
                    await this.loadAnnotations();
                },

                async loadAnnotations() {
                    this.selectedAnnotationId = '';
                    this.cancelDraft();
                    if (!this.selectedCaptureId) { this.annotations = []; this.redraw(); return; }
                    const d = await fetch(`${API}/captures/${this.selectedCaptureId}/annotations`).then(r => r.json());
                    this.annotations = d.items || [];
                    this.$nextTick(() => this.redraw());
                },

                currentCapture() {
                    return this.captures.find(c => c.id === this.selectedCaptureId) || null;
                },

                sortedAnnotations() {
                    return [...this.annotations].sort((a, b) => a.layer_z - b.layer_z);
                },

                applyPreset(p) {
                    this.newLabel = p.label;
                    this.newColor = p.color;
                    this.newLayerZ = p.layer_z;
                    this.newBaseElevation = p.base;
                    this.newHeightMeters = p.height;
                    if (p.tool) this.tool = p.tool;
                    this.redraw();
                },

                selectedAnnotation() {
                    return this.annotations.find(a => a.id === this.selectedAnnotationId) || null;
                },

                selectAnnotation(ann) {
                    this.selectedAnnotationId = ann.id;
                    this.editForm = {
                        label: ann.label,
                        color: ann.color,
                        layer_z: ann.layer_z,
                        base_elevation_meters: ann.base_elevation_meters,
                        height_meters: ann.height_meters,
                        notes: ann.notes || '',
                    };
                    this.redraw();
                },

                getNormPoints(ann) {
                    if (ann.polygon_norm && ann.polygon_norm.length) return ann.polygon_norm;
                    return [
                        [ann.x_norm, ann.y_norm],
                        [ann.x_norm + ann.w_norm, ann.y_norm],
                        [ann.x_norm + ann.w_norm, ann.y_norm + ann.h_norm],
                        [ann.x_norm, ann.y_norm + ann.h_norm],
                    ];
                },

                getNormCoord(e) {
                    const rect = this.$refs.canvas.getBoundingClientRect();
                    return [
                        Number(Math.min(1, Math.max(0, (e.clientX - rect.left) / rect.width)).toFixed(5)),
                        Number(Math.min(1, Math.max(0, (e.clientY - rect.top) / rect.height)).toFixed(5)),
                    ];
                },

                pointInPolygon(pt, poly) {
                    let inside = false;
                    for (let i = 0, j = poly.length - 1; i < poly.length; j = i++) {
                        const xi = poly[i][0], yi = poly[i][1];
                        const xj = poly[j][0], yj = poly[j][1];
                        const intersect = ((yi > pt[1]) !== (yj > pt[1])) &&
                            (pt[0] < ((xj - xi) * (pt[1] - yi)) / ((yj - yi) || 1e-9) + xi);
                        if (intersect) inside = !inside;
                    }
                    return inside;
                },

                onCanvasMouseDown(e) {
                    if (!this.selectedCaptureId) return;
                    const pt = this.getNormCoord(e);

                    if (this.tool === 'select') {
                        // 1. Check draggable vertex handles of currently selected shape
                        const sel = this.selectedAnnotation();
                        if (sel) {
                            const pts = this.getNormPoints(sel);
                            for (let i = 0; i < pts.length; i++) {
                                if (Math.hypot(pt[0] - pts[i][0], pt[1] - pts[i][1]) < 0.018) {
                                    sel.polygon_norm = pts.map(p => [...p]);
                                    this.draggingVertex = { ann: sel, idx: i };
                                    return;
                                }
                            }
                        }
                        // 2. Hit-test shapes from highest Z to lowest Z
                        const topDown = this.sortedAnnotations().slice().reverse();
                        for (const ann of topDown) {
                            const pts = this.getNormPoints(ann);
                            if (ann.shape_type === 'point' && Math.hypot(pt[0] - pts[0][0], pt[1] - pts[0][1]) < 0.022) {
                                this.selectAnnotation(ann);
                                return;
                            }
                            if (pts.length >= 3 && this.pointInPolygon(pt, pts)) {
                                this.selectAnnotation(ann);
                                return;
                            }
                            if (pt[0] >= ann.x_norm - 0.01 && pt[0] <= ann.x_norm + ann.w_norm + 0.01 && pt[1] >= ann.y_norm - 0.01 && pt[1] <= ann.y_norm + ann.h_norm + 0.01) {
                                this.selectAnnotation(ann);
                                return;
                            }
                        }
                        this.selectedAnnotationId = '';
                        this.redraw();
                        return;
                    }

                    if (this.tool === 'polygon') {
                        if (this.draftPoints.length >= 3) {
                            const first = this.draftPoints[0];
                            if (Math.hypot(pt[0] - first[0], pt[1] - first[1]) < 0.02) {
                                this.finishPolyDraft();
                                return;
                            }
                        }
                        this.draftPoints.push(pt);
                        this.redraw();
                        return;
                    }

                    if (this.tool === 'line') {
                        this.draftPoints.push(pt);
                        this.redraw();
                        return;
                    }

                    if (this.tool === 'point') {
                        this.createShape('point', [pt]);
                        return;
                    }

                    if (this.tool === 'rect') {
                        this.drawingRect = true;
                        this.rectStart = pt;
                        this.draftRect = { x: pt[0], y: pt[1], w: 0, h: 0 };
                        this.redraw();
                    }
                },

                onCanvasMouseMove(e) {
                    if (!this.selectedCaptureId) return;
                    const pt = this.getNormCoord(e);
                    this.cursorPt = pt;

                    if (this.draggingVertex) {
                        const { ann, idx } = this.draggingVertex;
                        ann.polygon_norm[idx] = pt;
                        this.redraw();
                        return;
                    }

                    if (this.drawingRect && this.rectStart) {
                        this.draftRect = {
                            x: Math.min(this.rectStart[0], pt[0]),
                            y: Math.min(this.rectStart[1], pt[1]),
                            w: Math.abs(pt[0] - this.rectStart[0]),
                            h: Math.abs(pt[1] - this.rectStart[1]),
                        };
                        this.redraw();
                        return;
                    }

                    if (this.draftPoints.length > 0) {
                        this.redraw();
                    }
                },

                async onCanvasMouseUp() {
                    if (this.draggingVertex) {
                        const { ann } = this.draggingVertex;
                        this.draggingVertex = null;
                        const res = await fetch(`${API}/annotations/${ann.id}`, {
                            method: 'PUT',
                            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF },
                            body: JSON.stringify({ polygon_norm: ann.polygon_norm }),
                        });
                        if (res.ok) {
                            const updated = await res.json();
                            this.annotations = this.annotations.map(a => a.id === updated.id ? updated : a);
                            this.feedback = `Vértice de '${updated.label}' salvo.`;
                        }
                        this.redraw();
                        return;
                    }

                    if (this.drawingRect && this.draftRect) {
                        this.drawingRect = false;
                        const r = this.draftRect;
                        this.draftRect = null;
                        if (r.w < 0.01 || r.h < 0.01) { this.redraw(); return; }
                        await this.createShape('rect', [
                            [r.x, r.y],
                            [r.x + r.w, r.y],
                            [r.x + r.w, r.y + r.h],
                            [r.x, r.y + r.h],
                        ]);
                    }
                },

                undoDraftPoint(e) {
                    if (['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName)) return;
                    if (this.draftPoints.length > 0) {
                        e.preventDefault();
                        this.draftPoints.pop();
                        this.redraw();
                    }
                },

                cancelDraft() {
                    this.draftPoints = [];
                    this.draftRect = null;
                    this.drawingRect = false;
                    this.draggingVertex = null;
                    this.redraw();
                },

                async finishPolyDraft() {
                    const pts = [...this.draftPoints];
                    const shapeType = this.tool === 'line' ? 'line' : 'polygon';
                    this.draftPoints = [];
                    if ((shapeType === 'polygon' && pts.length < 3) || (shapeType === 'line' && pts.length < 2)) {
                        this.redraw();
                        return;
                    }
                    await this.createShape(shapeType, pts);
                },

                async createShape(shapeType, points) {
                    const res = await fetch(`${API}/captures/${this.selectedCaptureId}/annotations`, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF },
                        body: JSON.stringify({
                            label: this.newLabel || 'area',
                            shape_type: shapeType,
                            color: this.newColor,
                            layer_z: this.newLayerZ,
                            height_meters: this.newHeightMeters,
                            base_elevation_meters: this.newBaseElevation,
                            polygon_norm: points,
                        }),
                    });
                    const created = await res.json();
                    if (res.ok) {
                        this.annotations.push(created);
                        this.selectAnnotation(created);
                        this.feedback = `Demarcação '${created.label}' (${shapeType}, ${points.length} pts, Z${created.layer_z}, h=${created.height_meters}m) salva!`;
                    } else {
                        this.feedback = `Erro ao salvar: ${created.detail || res.status}`;
                    }
                    this.redraw();
                },

                hexToRgba(hex, alpha) {
                    const clean = (hex || '#38bdf8').replace('#', '');
                    const n = parseInt(clean.length === 3 ? clean.split('').map(c => c + c).join('') : clean, 16);
                    return `rgba(${(n >> 16) & 255},${(n >> 8) & 255},${n & 255},${alpha})`;
                },

                redraw() {
                    const canvas = this.$refs.canvas;
                    const stage = this.$refs.stage;
                    if (!canvas || !stage) return;
                    const w = stage.clientWidth;
                    const h = stage.clientHeight;
                    if (!w || !h) return;

                    const dpr = window.devicePixelRatio || 1;
                    if (canvas.width !== Math.round(w * dpr) || canvas.height !== Math.round(h * dpr)) {
                        canvas.width = Math.round(w * dpr);
                        canvas.height = Math.round(h * dpr);
                    }
                    const ctx = canvas.getContext('2d');
                    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
                    ctx.clearRect(0, 0, w, h);

                    // 1. Draw saved annotations sorted by layer_z ascending
                    for (const ann of this.sortedAnnotations()) {
                        const pts = this.getNormPoints(ann).map(p => [p[0] * w, p[1] * h]);
                        const isSel = ann.id === this.selectedAnnotationId;
                        const shape = ann.shape_type || 'polygon';

                        ctx.save();
                        if (shape === 'point') {
                            ctx.beginPath();
                            ctx.arc(pts[0][0], pts[0][1], 7, 0, Math.PI * 2);
                            ctx.fillStyle = ann.color;
                            ctx.fill();
                            ctx.lineWidth = isSel ? 3 : 2;
                            ctx.strokeStyle = '#ffffff';
                            ctx.stroke();
                        } else if (shape === 'line') {
                            ctx.beginPath();
                            pts.forEach((p, idx) => idx === 0 ? ctx.moveTo(p[0], p[1]) : ctx.lineTo(p[0], p[1]));
                            ctx.lineWidth = isSel ? 4 : 3;
                            ctx.strokeStyle = isSel ? '#ffffff' : ann.color;
                            ctx.stroke();
                        } else {
                            ctx.beginPath();
                            pts.forEach((p, idx) => idx === 0 ? ctx.moveTo(p[0], p[1]) : ctx.lineTo(p[0], p[1]));
                            ctx.closePath();
                            ctx.fillStyle = this.hexToRgba(ann.color, isSel ? 0.34 : 0.22);
                            ctx.fill();
                            ctx.lineWidth = isSel ? 3 : 2;
                            ctx.strokeStyle = isSel ? '#ffffff' : ann.color;
                            ctx.stroke();
                        }

                        // Label badge
                        const tagText = `${ann.label} • Z${ann.layer_z} • h=${ann.height_meters}m`;
                        ctx.font = 'bold 11px Inter, system-ui, sans-serif';
                        const tw = ctx.measureText(tagText).width + 10;
                        const tx = Math.max(4, Math.min(w - tw - 4, pts[0][0]));
                        const ty = Math.max(20, pts[0][1] - 6);
                        ctx.fillStyle = ann.color;
                        ctx.fillRect(tx, ty - 15, tw, 17);
                        ctx.fillStyle = '#ffffff';
                        ctx.fillText(tagText, tx + 5, ty - 3);

                        // Vertex handles when selected
                        if (isSel) {
                            for (const p of pts) {
                                ctx.beginPath();
                                ctx.arc(p[0], p[1], 5.5, 0, Math.PI * 2);
                                ctx.fillStyle = '#ffffff';
                                ctx.fill();
                                ctx.lineWidth = 2;
                                ctx.strokeStyle = ann.color;
                                ctx.stroke();
                            }
                        }
                        ctx.restore();
                    }

                    // 2. Draw active point-to-point Polygon / Line draft
                    if ((this.tool === 'polygon' || this.tool === 'line') && this.draftPoints.length > 0) {
                        const pts = this.draftPoints.map(p => [p[0] * w, p[1] * h]);
                        ctx.save();
                        ctx.beginPath();
                        pts.forEach((p, idx) => idx === 0 ? ctx.moveTo(p[0], p[1]) : ctx.lineTo(p[0], p[1]));
                        if (this.cursorPt) {
                            ctx.lineTo(this.cursorPt[0] * w, this.cursorPt[1] * h);
                        }
                        if (this.tool === 'polygon' && pts.length >= 2) {
                            ctx.fillStyle = this.hexToRgba(this.newColor, 0.16);
                            ctx.fill();
                        }
                        ctx.setLineDash([6, 4]);
                        ctx.lineWidth = 2.5;
                        ctx.strokeStyle = this.newColor;
                        ctx.stroke();
                        ctx.setLineDash([]);

                        pts.forEach((p, idx) => {
                            const isCloseTarget = idx === 0 && this.tool === 'polygon' && pts.length >= 3;
                            ctx.beginPath();
                            ctx.arc(p[0], p[1], isCloseTarget ? 8 : 5, 0, Math.PI * 2);
                            ctx.fillStyle = isCloseTarget ? '#10b981' : '#ffffff';
                            ctx.fill();
                            ctx.lineWidth = 2;
                            ctx.strokeStyle = this.newColor;
                            ctx.stroke();
                        });
                        ctx.restore();
                    }

                    // 3. Draw active Rectangle draft
                    if (this.tool === 'rect' && this.draftRect) {
                        ctx.save();
                        ctx.setLineDash([6, 4]);
                        ctx.fillStyle = this.hexToRgba(this.newColor, 0.22);
                        ctx.strokeStyle = this.newColor;
                        ctx.lineWidth = 2.5;
                        ctx.fillRect(this.draftRect.x * w, this.draftRect.y * h, this.draftRect.w * w, this.draftRect.h * h);
                        ctx.strokeRect(this.draftRect.x * w, this.draftRect.y * h, this.draftRect.w * w, this.draftRect.h * h);
                        ctx.restore();
                    }
                },

                elevBarStyle(ann) {
                    const maxTop = Math.max(10, ...this.annotations.map(a => a.base_elevation_meters + a.height_meters));
                    const bottomPct = Math.max(0, (ann.base_elevation_meters / maxTop) * 82);
                    const heightPct = Math.max(12, (ann.height_meters / maxTop) * 82);
                    return `bottom:${bottomPct + 16}%;height:${heightPct}%;background:${ann.color};z-index:${10 + ann.layer_z};`;
                },

                async saveSelected() {
                    const ann = this.selectedAnnotation();
                    if (!ann) return;
                    const res = await fetch(`${API}/annotations/${ann.id}`, {
                        method: 'PUT',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF },
                        body: JSON.stringify({ ...this.editForm, polygon_norm: this.getNormPoints(ann) }),
                    });
                    const updated = await res.json();
                    if (res.ok) {
                        this.annotations = this.annotations.map(a => a.id === updated.id ? updated : a);
                        this.feedback = `Área '${updated.label}' salva.`;
                        this.redraw();
                    }
                },

                async bumpLayer(ann, delta) {
                    const nextZ = Math.max(0, ann.layer_z + delta);
                    const res = await fetch(`${API}/annotations/${ann.id}`, {
                        method: 'PUT',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF },
                        body: JSON.stringify({ layer_z: nextZ }),
                    });
                    const updated = await res.json();
                    if (res.ok) {
                        this.annotations = this.annotations.map(a => a.id === updated.id ? updated : a);
                        if (this.selectedAnnotationId === updated.id) this.editForm.layer_z = updated.layer_z;
                        this.redraw();
                    }
                },

                async deleteSelected() {
                    const ann = this.selectedAnnotation();
                    if (!ann) return;
                    await fetch(`${API}/annotations/${ann.id}`, {
                        method: 'DELETE',
                        headers: { 'X-CSRF-TOKEN': CSRF },
                    });
                    this.annotations = this.annotations.filter(a => a.id !== ann.id);
                    this.selectedAnnotationId = '';
                    this.feedback = `Demarcação '${ann.label}' excluída.`;
                    this.redraw();
                },
            };
        }
    </script>
</x-filament-panels::page>
