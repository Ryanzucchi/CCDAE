/**
 * Gerenciador da Biblioteca 3D de Imóveis (Kenney, Prédios Brasil, Kit Cidade):
 * - Carregamento sob demanda com cache em memória (deduplicação de requisições GLB)
 * - Seleção de LOD por distância
 * - Instancing (THREE.InstancedMesh) para renderização em massa de imóveis e mobiliário urbano
 */
export class IptuBuildingLibrary {
    constructor({
        catalogUrl = '/api/iptu/library/catalog',
        modelUrlTemplate = '/api/iptu/library/models/{id}',
    } = {}) {
        this.catalogUrl = catalogUrl;
        this.modelUrlTemplate = modelUrlTemplate;
        this.catalogCache = null;
        this.templateCache = new Map();
        this.inFlight = new Map();
    }

    async fetchCatalog(filters = {}) {
        const params = new URLSearchParams();
        Object.entries(filters).forEach(([k, v]) => {
            if (v) params.set(k, String(v));
        });
        const qs = params.toString();
        if (!qs && this.catalogCache) {
            return this.catalogCache;
        }

        const res = await fetch(qs ? `${this.catalogUrl}?${qs}` : this.catalogUrl, {
            headers: { Accept: 'application/json' },
        });
        if (!res.ok) {
            throw new Error(`Falha ao carregar catálogo 3D (${res.status})`);
        }
        const json = await res.json();
        if (!qs) this.catalogCache = json;
        return json;
    }

    modelUrl(modelId) {
        return this.modelUrlTemplate.replace('{id}', encodeURIComponent(modelId));
    }

    getLodForDistance(distanceMeters) {
        if (distanceMeters < 80) return 'lod3';
        if (distanceMeters < 250) return 'lod2';
        return 'lod1';
    }

    async loadTemplate(modelId) {
        if (this.templateCache.has(modelId)) {
            return this.templateCache.get(modelId);
        }
        if (this.inFlight.has(modelId)) {
            return this.inFlight.get(modelId);
        }
        if (typeof window.THREE?.GLTFLoader === 'undefined') {
            throw new Error('THREE.GLTFLoader não disponível');
        }

        const promise = new Promise((resolve, reject) => {
            const loader = new window.THREE.GLTFLoader();
            loader.load(
                this.modelUrl(modelId),
                (gltf) => {
                    this.templateCache.set(modelId, gltf.scene);
                    this.inFlight.delete(modelId);
                    resolve(gltf.scene);
                },
                undefined,
                (err) => {
                    this.inFlight.delete(modelId);
                    reject(err);
                }
            );
        });

        this.inFlight.set(modelId, promise);
        return promise;
    }

    async instantiate(modelId) {
        const template = await this.loadTemplate(modelId);
        return template.clone(true);
    }

    /**
     * Cria instâncias otimizadas via THREE.InstancedMesh para grandes quantidades de imóveis/elementos no mapa.
     * @param {string} modelId
     * @param {Array<{position: [number, number, number], rotationY?: number, scale?: [number, number, number]}>} transforms
     */
    async createInstancedGroup(modelId, transforms = []) {
        const THREE = window.THREE;
        if (!THREE || !transforms.length) return null;

        const template = await this.loadTemplate(modelId);
        const group = new THREE.Group();
        const dummy = new THREE.Object3D();

        template.traverse((child) => {
            if (!child.isMesh || !child.geometry) return;
            const instanced = new THREE.InstancedMesh(child.geometry, child.material, transforms.length);
            transforms.forEach((t, idx) => {
                dummy.position.set(...(t.position || [0, 0, 0]));
                dummy.rotation.set(0, t.rotationY || 0, 0);
                dummy.scale.set(...(t.scale || [1, 1, 1]));
                dummy.updateMatrix();
                instanced.setMatrixAt(idx, dummy.matrix);
            });
            instanced.instanceMatrix.needsUpdate = true;
            group.add(instanced);
        });

        return group;
    }
}
