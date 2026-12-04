export class IptuBuildingViewer {
    constructor(containerId = 'iptu-three-viewer') {
        this.container = document.getElementById(containerId);
        this.scene = null;
        this.camera = null;
        this.renderer = null;
        this.controls = null;
        this.currentModel = null;
        this.frameId = null;
    }

    init() {
        if (!this.container || this.renderer || typeof window.THREE === 'undefined') return;
        const THREE = window.THREE;
        const width = this.container.clientWidth || 360;
        const height = this.container.clientHeight || 288;

        this.scene = new THREE.Scene();
        this.scene.background = new THREE.Color(0x090f1d);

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

        this.scene.add(new THREE.HemisphereLight(0xffffff, 0x334155, 1.1));
        const sun = new THREE.DirectionalLight(0xffffff, 1.2);
        sun.position.set(20, 30, 15);
        this.scene.add(sun);
        this.scene.add(new THREE.GridHelper(40, 20, 0x334155, 0x1e293b));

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

    destroy() {
        if (this.frameId) cancelAnimationFrame(this.frameId);
        this.renderer?.dispose();
    }
}
