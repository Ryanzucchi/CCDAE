import { IptuBuildingLibrary } from './iptu-building-library';

/**
 * Constrói um grupo Three.js arquitetônico completo (embasamento, paredes,
 * portas, janelas por pavimento e telhado com beiral ou platibanda) respeitando
 * o polígono exato da edificação. Compartilhado entre o preview e o mapa 3D.
 */
export function createArchitecturalHouseGroup(THREE, rings, heightM = 6, typology = 'residencial', options = {}) {
    const rawOuter = rings?.[0];
    if (!Array.isArray(rawOuter)) return null;
    const outer = rawOuter.filter((p) => Array.isArray(p) && Number.isFinite(Number(p[0])) && Number.isFinite(Number(p[1])));
    if (outer.length < 3) return null;

    const toMetric = options.toMetric || ((pt, cx, cz, scaleX, scaleZ) => ({
        x: (Number(pt[0]) - cx) * scaleX,
        y: -(Number(pt[1]) - cz) * scaleZ,
    }));

    const cx = outer.reduce((acc, p) => acc + Number(p[0]), 0) / outer.length;
    const cz = outer.reduce((acc, p) => acc + Number(p[1]), 0) / outer.length;
    if (!Number.isFinite(cx) || !Number.isFinite(cz)) return null;
    const scaleX = 111320 * Math.cos((cz * Math.PI) / 180);
    const scaleZ = 110540;

    const pts2d = outer.map((p) => toMetric(p, cx, cz, scaleX, scaleZ));

    const buildShape = (ringList, expandMeters = 0) => {
        const shape = new THREE.Shape();
        const basePts = ringList[0].map((p) => toMetric(p, cx, cz, scaleX, scaleZ));
        const expanded = expandMeters !== 0
            ? basePts.map((pt) => {
                const len = Math.hypot(pt.x, pt.y) || 1;
                return { x: pt.x + (pt.x / len) * expandMeters, y: pt.y + (pt.y / len) * expandMeters };
            })
            : basePts;

        expanded.forEach((pt, idx) => {
            if (idx === 0) shape.moveTo(pt.x, pt.y);
            else shape.lineTo(pt.x, pt.y);
        });

        for (let r = 1; r < ringList.length; r++) {
            const hole = new THREE.Path();
            ringList[r].map((p) => toMetric(p, cx, cz, scaleX, scaleZ)).forEach((pt, idx) => {
                if (idx === 0) hole.moveTo(pt.x, pt.y);
                else hole.lineTo(pt.x, pt.y);
            });
            shape.holes.push(hole);
        }
        return shape;
    };

    const shape = buildShape(rings, 0);
    const roofOverhangShape = shape;
    const h = Math.max(3.0, Number(heightM) || 5.5);
    const floors = Math.max(1, Number(options.floors_count) || Math.max(1, Math.round(h / 3.0)));
    const roofShape = options.roof_shape || (typology === 'comercial' || typology === 'industrial' ? 'flat' : 'pitched');
    const plinthH = 0.35;
    const wallH = Math.max(2.4, h - plinthH);

    const palette = typology === 'comercial'
        ? { wall: 0xe2e8f0, roof: 0x334155, plinth: 0x475569, trim: 0x1e293b }
        : typology === 'industrial'
            ? { wall: 0xcbd5e1, roof: 0x475569, plinth: 0x334155, trim: 0x0f172a }
            : { wall: 0xfef3c7, roof: 0xb45309, plinth: 0x57534e, trim: 0x451a03 };

    const ds = Boolean(options.doubleSide);
    const group = new THREE.Group();

    const plinthGeo = new THREE.ExtrudeGeometry(shape, { depth: plinthH, bevelEnabled: false });
    plinthGeo.rotateX(-Math.PI / 2);
    group.add(new THREE.Mesh(plinthGeo, new THREE.MeshStandardMaterial({ color: palette.plinth, roughness: 0.9, side: ds ? THREE.DoubleSide : THREE.FrontSide })));

    const wallGeo = new THREE.ExtrudeGeometry(shape, { depth: wallH, bevelEnabled: false });
    wallGeo.rotateX(-Math.PI / 2);
    const wallMesh = new THREE.Mesh(wallGeo, new THREE.MeshStandardMaterial({ color: palette.wall, roughness: 0.78, metalness: 0.05, side: ds ? THREE.DoubleSide : THREE.FrontSide }));
    wallMesh.position.y = plinthH;
    group.add(wallMesh);

    const glassMat = new THREE.MeshStandardMaterial({ color: 0x1e3a5f, roughness: 0.15, metalness: 0.65, side: ds ? THREE.DoubleSide : THREE.FrontSide });
    const frameMat = new THREE.MeshStandardMaterial({ color: palette.trim, roughness: 0.6, side: ds ? THREE.DoubleSide : THREE.FrontSide });
    const doorMat = new THREE.MeshStandardMaterial({ color: typology === 'comercial' ? 0x0f172a : 0x78350f, roughness: 0.55, side: ds ? THREE.DoubleSide : THREE.FrontSide });

    let longestSeg = { idx: -1, len: 0 };
    const segments = [];
    for (let i = 0; i < pts2d.length - 1; i++) {
        const a = pts2d[i];
        const b = pts2d[i + 1];
        const dx = b.x - a.x;
        const dy = b.y - a.y;
        const len = Math.hypot(dx, dy);
        if (len < 1.8) continue;
        segments.push({ a, b, dx, dy, len });
        if (len > longestSeg.len) longestSeg = { idx: segments.length - 1, len };
    }

    const floorH = wallH / floors;
    segments.forEach((seg, sIdx) => {
        const ax = seg.a.x;
        const az = -seg.a.y;
        const bx = seg.b.x;
        const bz = -seg.b.y;
        const vx = bx - ax;
        const vz = bz - az;
        const angleY = Math.atan2(-vz, vx);
        const mx = (ax + bx) / 2;
        const mz = (az + bz) / 2;
        let nx = -vz / seg.len;
        let nz = vx / seg.len;
        if (nx * mx + nz * mz < 0) {
            nx = -nx;
            nz = -nz;
        }

        const slots = Math.max(1, Math.min(6, Math.floor((seg.len - 0.8) / 2.6)));
        for (let fl = 0; fl < floors; fl++) {
            const baseY = plinthH + fl * floorH;
            for (let sl = 0; sl < slots; sl++) {
                const t = (sl + 1) / (slots + 1);
                const px = ax + vx * t + nx * 0.06;
                const pz = az + vz * t + nz * 0.06;

                const isDoor = fl === 0 && sIdx === longestSeg.idx && sl === Math.floor(slots / 2);
                if (isDoor) {
                    const doorH = Math.min(2.15, floorH * 0.82);
                    const doorW = typology === 'comercial' ? 1.5 : 0.95;
                    const doorFrame = new THREE.Mesh(new THREE.BoxGeometry(doorW + 0.16, doorH + 0.08, 0.1), frameMat);
                    doorFrame.position.set(px, baseY + doorH / 2, pz);
                    doorFrame.rotation.y = angleY;
                    const doorLeaf = new THREE.Mesh(new THREE.BoxGeometry(doorW, doorH, 0.13), doorMat);
                    doorLeaf.position.set(px, baseY + doorH / 2, pz);
                    doorLeaf.rotation.y = angleY;
                    group.add(doorFrame, doorLeaf);
                } else {
                    const winH = Math.min(1.15, floorH * 0.48);
                    const winW = Math.min(1.3, seg.len / (slots + 1.5));
                    const winY = baseY + floorH * 0.56;
                    const winFrame = new THREE.Mesh(new THREE.BoxGeometry(winW + 0.14, winH + 0.14, 0.09), frameMat);
                    winFrame.position.set(px, winY, pz);
                    winFrame.rotation.y = angleY;
                    const winGlass = new THREE.Mesh(new THREE.BoxGeometry(winW, winH, 0.12), glassMat);
                    winGlass.position.set(px, winY, pz);
                    winGlass.rotation.y = angleY;
                    group.add(winFrame, winGlass);
                }
            }
        }
    });

    if (roofShape === 'flat') {
        const parapetGeo = new THREE.ExtrudeGeometry(roofOverhangShape, { depth: 0.45, bevelEnabled: false });
        parapetGeo.rotateX(-Math.PI / 2);
        const parapet = new THREE.Mesh(parapetGeo, new THREE.MeshStandardMaterial({ color: palette.roof, roughness: 0.7, side: ds ? THREE.DoubleSide : THREE.FrontSide }));
        parapet.position.y = plinthH + wallH;
        group.add(parapet);

        const boxDetail = new THREE.Mesh(
            new THREE.BoxGeometry(1.4, 0.85, 1.4),
            new THREE.MeshStandardMaterial({ color: 0x94a3b8, roughness: 0.5, side: ds ? THREE.DoubleSide : THREE.FrontSide })
        );
        boxDetail.position.set(0, plinthH + wallH + 0.85, 0);
        group.add(boxDetail);
    } else {
        const roofGeo = new THREE.ExtrudeGeometry(roofOverhangShape, {
            depth: 0.35,
            bevelEnabled: true,
            bevelThickness: Math.min(1.6, Math.max(0.75, wallH * 0.25)),
            bevelSize: 0.7,
            bevelSegments: 2,
        });
        roofGeo.rotateX(-Math.PI / 2);
        const roofMesh = new THREE.Mesh(roofGeo, new THREE.MeshStandardMaterial({ color: palette.roof, roughness: 0.65, metalness: 0.08, side: ds ? THREE.DoubleSide : THREE.FrontSide }));
        roofMesh.position.y = plinthH + wallH;
        group.add(roofMesh);
    }

    if (!options.skipEdges) {
        const edges = new THREE.LineSegments(
            new THREE.EdgesGeometry(wallGeo),
            new THREE.LineBasicMaterial({ color: 0x1e293b, transparent: true, opacity: 0.3 })
        );
        edges.position.y = plinthH;
        group.add(edges);
    }

    if (ds) {
        group.traverse((obj) => { obj.frustumCulled = false; });
    }

    return { group, cx, cy: cz, cz };
}

/**
 * Faz o merge de múltiplas casas Three.js em poucos draw calls agrupados por cor/material
 * (reduz milhares de draw calls para ~6–10 chamadas WebGL, mantendo 60 FPS).
 */
export function buildBatchedCityGroup(THREE, positionedGroups) {
    const buckets = new Map();
    const matCache = new Map();
    const tempMatrix = new THREE.Matrix4();

    for (const { group, px, py } of positionedGroups) {
        group.position.set(px, py, 0);
        group.rotation.set(Math.PI / 2, 0, 0);
        group.updateMatrixWorld(true);

        group.traverse((child) => {
            if (!child.isMesh || !child.geometry || !child.material) return;
            const mat = child.material;
            const colorHex = mat.color ? mat.color.getHexString() : 'cccccc';
            const key = `${colorHex}:${mat.roughness ?? 0.7}:${mat.metalness ?? 0.1}`;
            if (!buckets.has(key)) {
                buckets.set(key, []);
                matCache.set(key, mat);
            }
            const nonIdx = child.geometry.index ? child.geometry.toNonIndexed() : child.geometry.clone();
            nonIdx.applyMatrix4(child.matrixWorld);
            buckets.get(key).push(nonIdx);
        });
    }

    const batchGroup = new THREE.Group();
    for (const [key, geoms] of buckets.entries()) {
        if (!geoms.length) continue;
        let totalVerts = 0;
        for (const g of geoms) {
            const pos = g.getAttribute('position');
            if (pos) totalVerts += pos.count;
        }
        if (totalVerts === 0) continue;

        const positions = new Float32Array(totalVerts * 3);
        const normals = new Float32Array(totalVerts * 3);
        let offset = 0;

        for (const g of geoms) {
            const pos = g.getAttribute('position');
            if (!pos) continue;
            if (!g.getAttribute('normal')) g.computeVertexNormals();
            const norm = g.getAttribute('normal');
            positions.set(pos.array, offset * 3);
            if (norm) normals.set(norm.array, offset * 3);
            offset += pos.count;
            g.dispose();
        }

        const merged = new THREE.BufferGeometry();
        merged.setAttribute('position', new THREE.BufferAttribute(positions, 3));
        merged.setAttribute('normal', new THREE.BufferAttribute(normals, 3));
        const mesh = new THREE.Mesh(merged, matCache.get(key));
        mesh.frustumCulled = false;
        batchGroup.add(mesh);
    }

    return batchGroup;
}

/**
 * Compila uma casa em buffers brutos (Float32Array) agrupados por cor/material
 * para persistência no IndexedDB e reuso instantâneo sem re-triangular polígonos.
 */
export function compileHouseToRawBuffers(THREE, rings, heightM, typology, options = {}) {
    const built = createArchitecturalHouseGroup(THREE, rings, heightM, typology, {
        ...options,
        doubleSide: true,
        skipEdges: true,
    });
    if (!built) return null;

    built.group.position.set(0, 0, 0);
    built.group.rotation.set(Math.PI / 2, 0, 0);
    built.group.updateMatrixWorld(true);

    const buckets = new Map();
    built.group.traverse((child) => {
        if (!child.isMesh || !child.geometry || !child.material) return;
        const mat = child.material;
        const color = mat.color ? mat.color.getHex() : 0xcccccc;
        const roughness = mat.roughness ?? 0.7;
        const metalness = mat.metalness ?? 0.1;
        const key = `${color}:${roughness}:${metalness}`;
        if (!buckets.has(key)) buckets.set(key, { color, roughness, metalness, geoms: [] });

        const g = child.geometry.index ? child.geometry.toNonIndexed() : child.geometry.clone();
        g.applyMatrix4(child.matrixWorld);
        if (!g.getAttribute('normal')) g.computeVertexNormals();
        buckets.get(key).geoms.push(g);
    });

    const parts = [];
    for (const [key, b] of buckets.entries()) {
        let count = 0;
        b.geoms.forEach((g) => { count += g.getAttribute('position')?.count || 0; });
        if (!count) continue;
        const pos = new Float32Array(count * 3);
        const norm = new Float32Array(count * 3);
        let off = 0;
        b.geoms.forEach((g) => {
            const pAttr = g.getAttribute('position');
            const nAttr = g.getAttribute('normal');
            if (pAttr) {
                pos.set(pAttr.array, off * 3);
                if (nAttr) norm.set(nAttr.array, off * 3);
                off += pAttr.count;
            }
            g.dispose();
        });
        parts.push({ key, color: b.color, roughness: b.roughness, metalness: b.metalness, pos, norm });
    }

    // Libera geometrias temporárias usadas para compilar.
    built.group.traverse((c) => { if (c.isMesh && c.geometry) c.geometry.dispose(); });

    return { cx: built.cx, cy: built.cy ?? built.cz, parts };
}

/**
 * Funde buffers pré-compilados (do cache em memória / IndexedDB) em ~6 draw calls GPU.
 */
export function buildBatchedFromCompiledBuffers(THREE, items) {
    const buckets = new Map();
    for (const { compiled, px, py } of items) {
        for (const part of compiled.parts) {
            if (!buckets.has(part.key)) {
                buckets.set(part.key, {
                    color: part.color,
                    roughness: part.roughness,
                    metalness: part.metalness,
                    totalFloats: 0,
                    chunks: [],
                });
            }
            const b = buckets.get(part.key);
            b.totalFloats += part.pos.length;
            b.chunks.push({ pos: part.pos, norm: part.norm, px, py });
        }
    }

    const batchGroup = new THREE.Group();
    for (const b of buckets.values()) {
        if (!b.totalFloats) continue;
        const positions = new Float32Array(b.totalFloats);
        const normals = new Float32Array(b.totalFloats);
        let off = 0;

        for (const ch of b.chunks) {
            const srcPos = ch.pos;
            for (let i = 0; i < srcPos.length; i += 3) {
                positions[off + i] = srcPos[i] + ch.px;
                positions[off + i + 1] = srcPos[i + 1] + ch.py;
                positions[off + i + 2] = srcPos[i + 2];
            }
            normals.set(ch.norm, off);
            off += srcPos.length;
        }

        const geom = new THREE.BufferGeometry();
        geom.setAttribute('position', new THREE.BufferAttribute(positions, 3));
        geom.setAttribute('normal', new THREE.BufferAttribute(normals, 3));
        const mat = new THREE.MeshStandardMaterial({
            color: b.color,
            roughness: b.roughness,
            metalness: b.metalness,
            side: THREE.DoubleSide,
        });
        const mesh = new THREE.Mesh(geom, mat);
        mesh.frustumCulled = false;
        batchGroup.add(mesh);
    }

    return batchGroup;
}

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

    renderFootprintPreview(geojson, heightM = 6, typology = 'residencial', options = {}) {
        this.init();
        if (!this.scene || !geojson || typeof window.THREE === 'undefined') return;
        if (typeof geojson === 'string') {
            try {
                geojson = JSON.parse(geojson);
            } catch {
                return;
            }
        }
        const THREE = window.THREE;

        if (this.currentModel) {
            this.scene.remove(this.currentModel);
            this.currentModel = null;
        }

        const rings = geojson.type === 'MultiPolygon'
            ? (geojson.coordinates?.[0] || [])
            : (geojson.coordinates || []);
        const built = createArchitecturalHouseGroup(THREE, rings, heightM, typology, options);
        if (!built) return;

        this.currentModel = built.group;
        this.scene.add(this.currentModel);

        const box = new THREE.Box3().setFromObject(this.currentModel);
        const center = box.getCenter(new THREE.Vector3());
        const size = box.getSize(new THREE.Vector3());
        const maxDim = Math.max(size.x, size.y, size.z, 8);
        this.camera.position.set(center.x + maxDim * 1.35, center.y + maxDim * 1.05, center.z + maxDim * 1.35);
        this.controls?.target.copy(center);
        this.controls?.update();
    }
}
