<x-filament-panels::page>
    <style>
        .aa-wrap { display: flex; flex-direction: column; gap: 18px; color: #f4f4f5; }
        .aa-toolbar { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 12px; background: #18181b; border: 1px solid rgba(255, 255, 255, 0.08); border-radius: 14px; padding: 14px 16px; }
        .aa-main { display: grid; grid-template-columns: minmax(0, 1.55fr) minmax(330px, 1fr); gap: 16px; align-items: start; }
        @media (max-width: 1080px) { .aa-main { grid-template-columns: 1fr; } }
        .aa-stage-card { background: #18181b; border: 1px solid rgba(255, 255, 255, 0.08); border-radius: 14px; padding: 14px; }
        .aa-stage { position: relative; width: 100%; user-select: none; cursor: crosshair; overflow: hidden; border-radius: 10px; background: #09090b; border: 1px solid rgba(255, 255, 255, 0.08); }
        .aa-stage img { display: block; width: 100%; height: auto; pointer-events: none; }
        .aa-box { position: absolute; box-sizing: border-box; cursor: pointer; transition: box-shadow .12s; }
        .aa-box-selected { box-shadow: 0 0 0 2px #fff, 0 0 14px rgba(139, 92, 246, 0.75); }
        .aa-box-tag { position: absolute; top: -22px; left: -2px; white-space: nowrap; font-size: 11px; font-weight: 700; padding: 2px 6px; border-radius: 4px; color: #fff; pointer-events: none; }
        .aa-panel { display: flex; flex-direction: column; gap: 14px; }
        .aa-card { background: #18181b; border: 1px solid rgba(255, 255, 255, 0.08); border-radius: 14px; padding: 16px; }
        .aa-label { display: block; font-size: 12px; color: #a1a1aa; margin-bottom: 5px; font-weight: 500; }
        .aa-input { width: 100%; padding: 8px 10px; border-radius: 9px; border: 1px solid rgba(255, 255, 255, 0.14); background: #09090b; color: #f4f4f5; font-size: 13px; box-sizing: border-box; }
        .aa-btn { display: inline-flex; align-items: center; gap: 6px; padding: 8px 13px; border-radius: 9px; border: none; font-size: 12px; font-weight: 600; cursor: pointer; text-decoration: none; }
        .aa-btn-primary { background: #8b5cf6; color: #fff; }
        .aa-btn-sky { background: #0ea5e9; color: #082f49; }
        .aa-btn-red { background: rgba(244, 63, 94, 0.16); color: #fda4af; border: 1px solid rgba(244, 63, 94, 0.35); }
        .aa-btn-ghost { background: #27272a; color: #f4f4f5; border: 1px solid rgba(255, 255, 255, 0.12); }
        .aa-presets { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 10px; }
        .aa-chip { padding: 4px 10px; border-radius: 999px; font-size: 11px; font-weight: 600; border: 1px solid rgba(255, 255, 255, 0.14); background: #27272a; color: #e4e4e7; cursor: pointer; }
        .aa-chip-active { border-color: #fff; color: #fff; }
        .aa-layer-list { display: flex; flex-direction: column; gap: 8px; max-height: 280px; overflow-y: auto; }
        .aa-layer-item { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 9px 11px; border-radius: 9px; background: #09090b; border: 1px solid rgba(255, 255, 255, 0.08); cursor: pointer; font-size: 12px; }
        .aa-layer-item-active { border-color: #8b5cf6; background: rgba(139, 92, 246, 0.14); }
        .aa-elev-chart { position: relative; height: 150px; background: #09090b; border: 1px solid rgba(255, 255, 255, 0.08); border-radius: 10px; padding: 8px; display: flex; align-items: flex-end; gap: 10px; overflow-x: auto; }
        .aa-elev-col { display: flex; flex-direction: column; align-items: center; min-width: 68px; height: 100%; justify-content: flex-end; position: relative; }
        .aa-elev-bar { width: 42px; border-radius: 4px; position: absolute; display: flex; align-items: center; justify-content: center; font-size: 10px; font-weight: 700; color: #fff; text-shadow: 0 1px 2px #000; }
        .aa-feedback { padding: 8px 12px; border-radius: 8px; background: rgba(16, 185, 129, 0.16); border: 1px solid rgba(16, 185, 129, 0.35); color: #6ee7b7; font-size: 12px; }
    </style>

    <div x-data="areaAnnotatorApp()" x-init="init()" class="aa-wrap">
        <!-- Toolbar -->
        <div class="aa-toolbar">
            <div style="flex:1;min-width:220px;">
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
            <a href="/ia/geocollector" class="aa-btn aa-btn-ghost">Voltar ao GeoCollector</a>
        </div>

        <template x-if="feedback">
            <div class="aa-feedback" x-text="feedback"></div>
        </template>

        <div class="aa-main">
            <!-- Left: Interactive Image Canvas -->
            <div class="aa-stage-card">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;font-size:12px;color:#94a3b8;">
                    <span>Clique e arraste sobre a imagem para marcar uma área (camadas maiores ficam sobrepostas às menores).</span>
                    <span x-show="currentCapture()" x-text="currentCapture() ? ('Coord: ' + currentCapture().latitude.toFixed(6) + ', ' + currentCapture().longitude.toFixed(6) + ' • FOV ' + (currentCapture().fov || 90) + '°') : ''"></span>
                </div>

                <div
                    x-ref="stage"
                    class="aa-stage"
                    @mousedown="startDraw($event)"
                    @mousemove="moveDraw($event)"
                    @mouseup="endDraw($event)"
                >
                    <template x-if="selectedCaptureId">
                        <img :src="'/ia/geocollector-api/captures/' + selectedCaptureId + '/image'" alt="Captura" />
                    </template>
                    <template x-if="!selectedCaptureId">
                        <div style="height:400px;display:grid;place-items:center;color:#64748b;font-size:13px;">Selecione uma coleção com capturas para anotar áreas.</div>
                    </template>

                    <!-- Saved layered boxes sorted by layer_z -->
                    <template x-for="ann in sortedAnnotations()" :key="ann.id">
                        <div
                            class="aa-box"
                            :class="selectedAnnotationId === ann.id ? 'aa-box-selected' : ''"
                            :style="boxStyle(ann)"
                            @mousedown.stop="selectAnnotation(ann)"
                        >
                            <div
                                class="aa-box-tag"
                                :style="'background:' + ann.color"
                                x-text="ann.label + ' • Z' + ann.layer_z + ' • h=' + ann.height_meters + 'm (' + ann.base_elevation_meters + '–' + (ann.base_elevation_meters + ann.height_meters).toFixed(1) + 'm)'"
                            ></div>
                        </div>
                    </template>

                    <!-- Active drawing preview -->
                    <template x-if="draftBox">
                        <div
                            class="aa-box"
                            :style="'left:' + (draftBox.x * 100) + '%;top:' + (draftBox.y * 100) + '%;width:' + (draftBox.w * 100) + '%;height:' + (draftBox.h * 100) + '%;border:2px dashed ' + newColor + ';background:' + hexToRgba(newColor, 0.22) + ';z-index:9999;'"
                        ></div>
                    </template>
                </div>
            </div>

            <!-- Right: New Area Defaults + Layer Stack + Selected Inspector + Elevation Profile -->
            <div class="aa-panel">
                <div class="aa-card">
                    <div style="font-size:13px;font-weight:700;margin-bottom:8px;">Configuração da Próxima Marcação</div>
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
                    <div style="display:grid;grid-template-columns:1fr 70px;gap:8px;margin-bottom:8px;">
                        <div>
                            <label class="aa-label">Nome da Área</label>
                            <input type="text" x-model="newLabel" placeholder="Ex: janela, porta, fachada" class="aa-input" />
                        </div>
                        <div>
                            <label class="aa-label">Cor</label>
                            <input type="color" x-model="newColor" class="aa-input" style="height:36px;padding:2px;" />
                        </div>
                    </div>
                    <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px;">
                        <div>
                            <label class="aa-label">Camada (Z)</label>
                            <input type="number" min="0" x-model.number="newLayerZ" class="aa-input" />
                        </div>
                        <div>
                            <label class="aa-label">Base (m)</label>
                            <input type="number" step="0.1" x-model.number="newBaseElevation" class="aa-input" />
                        </div>
                        <div>
                            <label class="aa-label">Altura (m)</label>
                            <input type="number" step="0.1" min="0.1" x-model.number="newHeightMeters" class="aa-input" />
                        </div>
                    </div>
                </div>

                <!-- Selected Area Editor -->
                <template x-if="selectedAnnotation()">
                    <div class="aa-card" style="border-color:#8b5cf6;">
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
                            <strong style="font-size:13px;">Editar Área Selecionada</strong>
                            <div style="display:flex;gap:4px;">
                                <button @click="bumpLayer(selectedAnnotation(), 1)" class="aa-btn aa-btn-ghost" title="Trazer para frente (+Z)">+Z</button>
                                <button @click="bumpLayer(selectedAnnotation(), -1)" class="aa-btn aa-btn-ghost" title="Enviar para trás (-Z)">-Z</button>
                            </div>
                        </div>
                        <div style="display:grid;grid-template-columns:1fr 70px;gap:8px;margin-bottom:8px;">
                            <div><label class="aa-label">Nome</label><input type="text" x-model="editForm.label" class="aa-input" /></div>
                            <div><label class="aa-label">Cor</label><input type="color" x-model="editForm.color" class="aa-input" style="height:36px;padding:2px;" /></div>
                        </div>
                        <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px;margin-bottom:8px;">
                            <div><label class="aa-label">Camada (Z)</label><input type="number" min="0" x-model.number="editForm.layer_z" class="aa-input" /></div>
                            <div><label class="aa-label">Base (m)</label><input type="number" step="0.1" x-model.number="editForm.base_elevation_meters" class="aa-input" /></div>
                            <div><label class="aa-label">Altura (m)</label><input type="number" step="0.1" min="0.1" x-model.number="editForm.height_meters" class="aa-input" /></div>
                        </div>
                        <div style="margin-bottom:10px;">
                            <label class="aa-label">Observações</label>
                            <input type="text" x-model="editForm.notes" placeholder="Ex: janela 2º pavimento sobre fachada" class="aa-input" />
                        </div>
                        <div style="display:flex;gap:8px;">
                            <button @click="saveSelected()" class="aa-btn aa-btn-primary">Salvar Alterações</button>
                            <button @click="deleteSelected()" class="aa-btn aa-btn-red">Excluir</button>
                        </div>
                    </div>
                </template>

                <!-- Layer List -->
                <div class="aa-card">
                    <div style="font-size:13px;font-weight:700;margin-bottom:8px;" x-text="'Camadas & Áreas Marcadas (' + annotations.length + ')'"></div>
                    <template x-if="annotations.length === 0">
                        <p style="font-size:12px;color:#94a3b8;margin:0;">Nenhuma área marcada nesta imagem. Arraste sobre a imagem à esquerda.</p>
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
                                        <span style="color:#94a3b8;" x-text="' • Z' + ann.layer_z"></span>
                                        <div style="font-size:11px;color:#94a3b8;" x-text="'Base: ' + ann.base_elevation_meters + 'm | Altura: ' + ann.height_meters + 'm | Topo: ' + (ann.base_elevation_meters + ann.height_meters).toFixed(1) + 'm'"></div>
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

                <!-- Vertical Height / Elevation Profile -->
                <div class="aa-card">
                    <div style="font-size:13px;font-weight:700;margin-bottom:8px;">Perfil de Alturas & Sobreposição (metros)</div>
                    <div class="aa-elev-chart">
                        <template x-for="ann in sortedAnnotations()" :key="'elev-' + ann.id">
                            <div class="aa-elev-col" @click="selectAnnotation(ann)" style="cursor:pointer;">
                                <div
                                    class="aa-elev-bar"
                                    :style="elevBarStyle(ann)"
                                    x-text="ann.height_meters + 'm'"
                                ></div>
                                <span style="font-size:10px;color:#cbd5e1;margin-top:4px;z-index:2;" x-text="ann.label"></span>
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
                presets: [
                    { label: 'fachada', color: '#3b82f6', layer_z: 1, base: 0.0, height: 6.0 },
                    { label: 'telhado', color: '#f97316', layer_z: 1, base: 6.0, height: 2.0 },
                    { label: 'muro', color: '#eab308', layer_z: 2, base: 0.0, height: 2.2 },
                    { label: 'porta', color: '#10b981', layer_z: 3, base: 0.0, height: 2.1 },
                    { label: 'janela', color: '#38bdf8', layer_z: 4, base: 1.4, height: 1.2 },
                    { label: 'pavimento', color: '#a855f7', layer_z: 2, base: 3.0, height: 3.0 },
                ],
                newLabel: 'janela',
                newColor: '#38bdf8',
                newLayerZ: 4,
                newBaseElevation: 1.4,
                newHeightMeters: 1.2,
                drawing: false,
                startPt: null,
                draftBox: null,
                editForm: { label: '', color: '#38bdf8', layer_z: 1, base_elevation_meters: 0, height_meters: 1, notes: '' },

                async init() {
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

                async loadCaptures(preferredCaptureId = null) {
                    if (!this.selectedCollection) return;
                    const d = await fetch(`${API}/collections/${this.selectedCollection}/captures?per_page=100`).then(r => r.json());
                    this.captures = d.items || [];
                    this.selectedCaptureId = preferredCaptureId || (this.captures[0]?.id || '');
                    await this.loadAnnotations();
                },

                async loadAnnotations() {
                    this.selectedAnnotationId = '';
                    if (!this.selectedCaptureId) { this.annotations = []; return; }
                    const d = await fetch(`${API}/captures/${this.selectedCaptureId}/annotations`).then(r => r.json());
                    this.annotations = d.items || [];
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
                },

                hexToRgba(hex, alpha) {
                    const clean = (hex || '#38bdf8').replace('#', '');
                    const n = parseInt(clean.length === 3 ? clean.split('').map(c => c + c).join('') : clean, 16);
                    const r = (n >> 16) & 255, g = (n >> 8) & 255, b = n & 255;
                    return `rgba(${r},${g},${b},${alpha})`;
                },

                boxStyle(ann) {
                    return [
                        `left:${ann.x_norm * 100}%`,
                        `top:${ann.y_norm * 100}%`,
                        `width:${ann.w_norm * 100}%`,
                        `height:${ann.h_norm * 100}%`,
                        `z-index:${10 + ann.layer_z}`,
                        `border:2px solid ${ann.color}`,
                        `background:${this.hexToRgba(ann.color, 0.24)}`,
                    ].join(';');
                },

                elevBarStyle(ann) {
                    const maxTop = Math.max(10, ...this.annotations.map(a => a.base_elevation_meters + a.height_meters));
                    const bottomPct = Math.max(0, (ann.base_elevation_meters / maxTop) * 82);
                    const heightPct = Math.max(12, (ann.height_meters / maxTop) * 82);
                    return `bottom:${bottomPct + 16}%;height:${heightPct}%;background:${ann.color};z-index:${10 + ann.layer_z};`;
                },

                startDraw(e) {
                    if (!this.selectedCaptureId) return;
                    const rect = this.$refs.stage.getBoundingClientRect();
                    const x = Math.min(1, Math.max(0, (e.clientX - rect.left) / rect.width));
                    const y = Math.min(1, Math.max(0, (e.clientY - rect.top) / rect.height));
                    this.drawing = true;
                    this.startPt = { x, y };
                    this.draftBox = { x, y, w: 0, h: 0 };
                },

                moveDraw(e) {
                    if (!this.drawing || !this.startPt) return;
                    const rect = this.$refs.stage.getBoundingClientRect();
                    const cx = Math.min(1, Math.max(0, (e.clientX - rect.left) / rect.width));
                    const cy = Math.min(1, Math.max(0, (e.clientY - rect.top) / rect.height));
                    this.draftBox = {
                        x: Math.min(this.startPt.x, cx),
                        y: Math.min(this.startPt.y, cy),
                        w: Math.abs(cx - this.startPt.x),
                        h: Math.abs(cy - this.startPt.y),
                    };
                },

                async endDraw() {
                    if (!this.drawing || !this.draftBox) return;
                    this.drawing = false;
                    const box = this.draftBox;
                    this.draftBox = null;
                    if (box.w < 0.015 || box.h < 0.015) return;

                    const res = await fetch(`${API}/captures/${this.selectedCaptureId}/annotations`, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF },
                        body: JSON.stringify({
                            label: this.newLabel || 'area',
                            color: this.newColor,
                            layer_z: this.newLayerZ,
                            height_meters: this.newHeightMeters,
                            base_elevation_meters: this.newBaseElevation,
                            x_norm: Number(box.x.toFixed(5)),
                            y_norm: Number(box.y.toFixed(5)),
                            w_norm: Number(box.w.toFixed(5)),
                            h_norm: Number(box.h.toFixed(5)),
                        }),
                    });
                    const created = await res.json();
                    if (res.ok) {
                        this.annotations.push(created);
                        this.selectAnnotation(created);
                        this.feedback = `Área '${created.label}' salva (Z${created.layer_z}, altura ${created.height_meters}m).`;
                    }
                },

                async saveSelected() {
                    const ann = this.selectedAnnotation();
                    if (!ann) return;
                    const res = await fetch(`${API}/annotations/${ann.id}`, {
                        method: 'PUT',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF },
                        body: JSON.stringify(this.editForm),
                    });
                    const updated = await res.json();
                    if (res.ok) {
                        this.annotations = this.annotations.map(a => a.id === updated.id ? updated : a);
                        this.feedback = `Área '${updated.label}' atualizada (Z${updated.layer_z}, h=${updated.height_meters}m).`;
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
                    this.feedback = `Área '${ann.label}' removida.`;
                },
            };
        }
    </script>
</x-filament-panels::page>
