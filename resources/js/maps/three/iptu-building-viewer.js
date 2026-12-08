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

    renderFootprintPreview(geojson, heightM = 6, typology = 'residencial') {
        this.init();
        if (!this.scene || !geojson || typeof window.THREE === 'undefined') return;
        const THREE = window.THREE;

        if (this.currentModel) {
            this.scene.remove(this.currentModel);
            this.currentModel = null;
        }

        const rings = geojson.type === 'MultiPolygon'
            ? (geojson.coordinates?.[0] || [])
            : (geojson.coordinates || []);
        const outer = rings[0];
        if (!Array.isArray(outer) || outer.length < 3) return;

        const cx = outer.reduce((acc, p) => acc + p[0], 0) / outer.length;
        const cz = outer.reduce((acc, p) => acc + p[1], 0) / outer.length;
        const scaleX = 111320 * Math.cos((cz * Math.PI) / 180);
        const scaleZ = 110540;

        const buildShape = (ringList) => {
            const shape = new THREE.Shape();
            ringList[0].forEach((p, idx) => {
                const x = (p[0] - cx) * scaleX;
                const y = -(p[1] - cz) * scaleZ;
                if (idx === 0) shape.moveTo(x, y);
                else shape.lineTo(x, y);
            });
            for (let r = 1; r < ringList.length; r++) {
                const hole = new THREE.Path();
                ringList[r].forEach((p, idx) => {
                    const x = (p[0] - cx) * scaleX;
                    const y = -(p[1] - cz) * scaleZ;
                    if (idx === 0) hole.moveTo(x, y);
                    else hole.lineTo(x, y);
                });
                shape.holes.push(hole);
            }
            return shape;
        };

        const shape = buildShape(rings);
        const h = Math.max(2.8, Number(heightM) || 5.5);
        const plinthH = 0.35;
        const wallH = Math.max(2.2, h - plinthH);

        const palette = typology === 'comercial'
            ? { wall: 0xe2e8f0, roof: 0x334155, plinth: 0x475569 }
            : typology === 'industrial'
                ? { wall: 0xcbd5e1, roof: 0x475569, plinth: 0x334155 }
                : { wall: 0xfef3c7, roof: 0xb45309, plinth: 0x57534e };

        const group = new THREE.Group();

        const plinthGeo = new THREE.ExtrudeGeometry(shape, { depth: plinthH, bevelEnabled: false });
        plinthGeo.rotateX(-Math.PI / 2);
        group.add(new THREE.Mesh(plinthGeo, new THREE.MeshStandardMaterial({ color: palette.plinth, roughness: 0.9 })));

        const wallGeo = new THREE.ExtrudeGeometry(shape, { depth: wallH, bevelEnabled: false });
        wallGeo.rotateX(-Math.PI / 2);
        const wallMesh = new THREE.Mesh(wallGeo, new THREE.MeshStandardMaterial({ color: palette.wall, roughness: 0.78, metalness: 0.05 }));
        wallMesh.position.y = plinthH;
        group.add(wallMesh);

        const roofGeo = new THREE.ExtrudeGeometry(shape, {
            depth: 0.55,
            bevelEnabled: true,
            bevelThickness: Math.min(1.4, Math.max(0.6, wallH * 0.22)),
            bevelSize: 0.45,
            bevelSegments: 2,
        });
        roofGeo.rotateX(-Math.PI / 2);
        const roofMesh = new THREE.Mesh(roofGeo, new THREE.MeshStandardMaterial({ color: palette.roof, roughness: 0.65, metalness: 0.1 }));
        roofMesh.position.y = plinthH + wallH;
        group.add(roofMesh);

        const edges = new THREE.LineSegments(
            new THREE.EdgesGeometry(wallGeo),
            new THREE.LineBasicMaterial({ color: 0x1e293b, transparent: true, opacity: 0.35 })
        );
        edges.position.y = plinthH;
        group.add(edges);

        this.currentModel = group;
        this.scene.add(group);

        const box = new THREE.Box3().setFromObject(group);
        const center = box.getCenter(new THREE.Vector3());
        const size = box.getSize(new THREE.Vector3());
        const maxDim = Math.max(size.x, size.y, size.z, 8);
        this.camera.position.set(center.x + maxDim * 1.35, center.y + maxDim * 1.05, center.z + maxDim * 1.35);
        this.controls?.target.copy(center);
        this.controls?.update();
    }
}
