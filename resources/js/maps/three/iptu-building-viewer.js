import { IptuBuildingLibrary } from './iptu-building-library';

export class IptuBuildingViewer {
    constructor(containerId = 'iptu-three-viewer') {
        this.container = document.getElementById(containerId);
        this.scene = null;
        this.camera = null;
        this.renderer = null;
        this.controls = null;
        this.currentModel = null;
        this.frameId = null;
        this.library = new IptuBuildingLibrary();
    }

    init() {
        if (!this.container || this.renderer || typeof window.THREE === 'undefined') return;
        const THREE = window.THREE;
        const width = this.container.clientWidth || 360;
        const height = this.container.clientHeight || 288;

        const isDark = document.documentElement.classList.contains('dark');
        this.scene = new THREE.Scene();
        this.scene.background = new THREE.Color(isDark ? 0x090f1d : 0xf1f5f9);

        this.camera = new THREE.PerspectiveCamera(45, width / height, 0.1, 1000);
        this.camera.position.set(18, 16, 18);

        this.renderer = new THREE.WebGLRenderer({ antialias: true });
        this.renderer.setSize(width, height);
        this.renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
        this.container.replaceChildren(this.renderer.domElement);

        if (THREE.OrbitControls) {
            this.controls = new THREE.OrbitControls(this.camera, this.renderer.domElement);
            this.controls.enableDamping = true;
        }

        this.scene.add(new THREE.HemisphereLight(0xffffff, isDark ? 0x334155 : 0x94a3b8, 1.1));
        const sun = new THREE.DirectionalLight(0xffffff, 1.2);
        sun.position.set(20, 30, 15);
        this.scene.add(sun);
        this.scene.add(new THREE.GridHelper(40, 20, isDark ? 0x334155 : 0x94a3b8, isDark ? 0x1e293b : 0xcbd5e1));

        const animate = () => {
            this.frameId = requestAnimationFrame(animate);
            this.controls?.update();
            this.renderer.render(this.scene, this.camera);
        };
        animate();
    }

    loadGlb(url) {
        this.init();
        if (!this.scene || typeof window.THREE?.GLTFLoader === 'undefined') return;

        if (this.currentModel) {
            this.scene.remove(this.currentModel);
            this.currentModel = null;
        }

        const loader = new window.THREE.GLTFLoader();
        loader.load(
            url,
            (gltf) => {
                this.currentModel = gltf.scene;
                this.scene.add(this.currentModel);
                const box = new window.THREE.Box3().setFromObject(this.currentModel);
                const center = box.getCenter(new window.THREE.Vector3());
                const size = box.getSize(new window.THREE.Vector3());
                const maxDim = Math.max(size.x, size.y, size.z, 6);
                this.camera.position.set(center.x + maxDim * 1.4, center.y + maxDim * 1.1, center.z + maxDim * 1.4);
                this.controls?.target.copy(center);
                this.controls?.update();
            },
            undefined,
            (err) => console.error('Erro ao carregar GLB:', err)
        );
    }

    async loadLibraryModel(modelId) {
        this.init();
        if (!this.scene || !modelId) return;

        if (this.currentModel) {
            this.scene.remove(this.currentModel);
            this.currentModel = null;
        }

        try {
            const instance = await this.library.instantiate(modelId);
            this.currentModel = instance;
            this.scene.add(this.currentModel);
            const box = new window.THREE.Box3().setFromObject(this.currentModel);
            const center = box.getCenter(new window.THREE.Vector3());
            const size = box.getSize(new window.THREE.Vector3());
            const maxDim = Math.max(size.x, size.y, size.z, 6);
            this.camera.position.set(center.x + maxDim * 1.4, center.y + maxDim * 1.1, center.z + maxDim * 1.4);
            this.controls?.target.copy(center);
            this.controls?.update();
        } catch (err) {
            console.error('Erro ao carregar modelo da biblioteca 3D:', err);
        }
    }

    destroy() {
        if (this.frameId) cancelAnimationFrame(this.frameId);
        this.renderer?.dispose();
    }

    renderFootprintPreview(geojson, heightM = 6) {
        this.init();
        if (!this.scene || !geojson || typeof window.THREE === 'undefined') return;
        const THREE = window.THREE;

        if (this.currentModel) {
            this.scene.remove(this.currentModel);
            this.currentModel = null;
        }

        const coords = geojson.type === 'MultiPolygon'
            ? geojson.coordinates?.[0]?.[0]
            : geojson.coordinates?.[0];
        if (!Array.isArray(coords) || coords.length < 3) return;

        const cx = coords.reduce((acc, p) => acc + p[0], 0) / coords.length;
        const cz = coords.reduce((acc, p) => acc + p[1], 0) / coords.length;
        const scaleX = 111320 * Math.cos((cz * Math.PI) / 180);
        const scaleZ = 110540;

        const shape = new THREE.Shape();
        coords.forEach((p, idx) => {
            const x = (p[0] - cx) * scaleX;
            const y = -(p[1] - cz) * scaleZ;
            if (idx === 0) shape.moveTo(x, y);
            else shape.lineTo(x, y);
        });

        const h = Math.max(2.5, Number(heightM) || 6);
        const geometry = new THREE.ExtrudeGeometry(shape, { depth: h, bevelEnabled: false });
        geometry.rotateX(-Math.PI / 2);

        const group = new THREE.Group();
        const wallMesh = new THREE.Mesh(
            geometry,
            new THREE.MeshStandardMaterial({ color: 0x38bdf8, roughness: 0.75, metalness: 0.1 })
        );
        const edges = new THREE.LineSegments(
            new THREE.EdgesGeometry(geometry),
            new THREE.LineBasicMaterial({ color: 0xfacc15 })
        );
        group.add(wallMesh, edges);
        this.currentModel = group;
        this.scene.add(group);

        const box = new THREE.Box3().setFromObject(group);
        const center = box.getCenter(new THREE.Vector3());
        const size = box.getSize(new THREE.Vector3());
        const maxDim = Math.max(size.x, size.y, size.z, 8);
        this.camera.position.set(center.x + maxDim * 1.4, center.y + maxDim * 1.1, center.z + maxDim * 1.4);
        this.controls?.target.copy(center);
        this.controls?.update();
    }
}
