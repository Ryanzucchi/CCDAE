import { useEffect, useRef, useState } from 'react'

const API_HOST = import.meta.env.VITE_API_BASE_URL || 'http://localhost:8300'
const API_BASE = `${API_HOST}/api/v1`
const WS_BASE = API_HOST.replace(/^http/, 'ws') + '/api/v1'

declare global {
  interface Window {
    Cesium?: any
  }
}

type Tab = 'dashboard' | 'routes' | 'collections' | 'monitoring' | 'gallery'

interface RouteItem {
  id: string
  name: string
  description: string | null
  source_format: string
  points_count: number
  created_at: string
}

interface CollectionItem {
  id: string
  name: string
  route_id: string
  status: string
  provider: string
  camera_mode: string
  total_points: number
  total_expected_captures: number
  completed_captures: number
  failed_captures: number
  progress_pct: number
}

interface CaptureItem {
  id: string
  capture_point_id: string
  angle_name: string
  heading: number
  pitch: number
  roll: number
  altitude: number
  latitude: number
  longitude: number
  provider: string
  size_bytes: number
  sha256_hash: string
  status: string
  presigned_url: string | null
  captured_at: string
}

interface ProgressPoint {
  id: string
  order: number
  latitude: number
  longitude: number
  status: string
  attempts: number
  last_error: string | null
}

interface ProgressEvent {
  id: string
  event_type: string
  message: string
  created_at: string
}

export default function App() {
  const [tab, setTab] = useState<Tab>('dashboard')
  const [health, setHealth] = useState<Record<string, string>>({})
  const [routes, setRoutes] = useState<RouteItem[]>([])
  const [collections, setCollections] = useState<CollectionItem[]>([])
  const [workers, setWorkers] = useState<{ id: string; hostname: string; queue: string; status: string; last_heartbeat_at: string }[]>([])
  const [selectedCollection, setSelectedCollection] = useState<string>('')
  const [captures, setCaptures] = useState<CaptureItem[]>([])
  const [progressPoints, setProgressPoints] = useState<ProgressPoint[]>([])
  const [progressEvents, setProgressEvents] = useState<ProgressEvent[]>([])
  const [latestCapture, setLatestCapture] = useState<CaptureItem | null>(null)
  const [feedback, setFeedback] = useState<string>('')

  // Route creation / import / generation state
  const [routeName, setRouteName] = useState('')
  const [coordsText, setCoordsText] = useState('-16.0715,-57.6789\n-16.0735,-57.6810\n-16.0700,-57.6760')
  const [importName, setImportName] = useState('')
  const [importFile, setImportFile] = useState<File | null>(null)
  const [genRouteId, setGenRouteId] = useState('')
  const [genMode, setGenMode] = useState<'line' | 'polygon'>('line')
  const [genStep, setGenStep] = useState(50)
  const mapContainerRef = useRef<HTMLDivElement | null>(null)
  const viewerRef = useRef<any>(null)

  // Collection creation state
  const [colName, setColName] = useState('')
  const [colRouteId, setColRouteId] = useState('')
  const [colProvider, setColProvider] = useState<'cesium_osm' | 'google_3d_tiles'>('cesium_osm')
  const [colMode, setColMode] = useState<'fixed' | 'orbit'>('fixed')
  const [altitude, setAltitude] = useState(150)
  const [distance, setDistance] = useState(80)
  const [width, setWidth] = useState(1280)
  const [height, setHeight] = useState(720)
  const [stabilizeMs, setStabilizeMs] = useState(1200)

  // Gallery compare state
  const [compareIds, setCompareIds] = useState<string[]>([])

  const loadAll = async () => {
    try {
      const [h, r, c, w] = await Promise.all([
        fetch(`${API_BASE}/health`).then((x) => x.json()),
        fetch(`${API_BASE}/routes`).then((x) => x.json()),
        fetch(`${API_BASE}/collections`).then((x) => x.json()),
        fetch(`${API_BASE}/workers`).then((x) => x.json()),
      ])
      setHealth(h.services || {})
      setRoutes(r.items || [])
      setCollections(c.items || [])
      setWorkers(w.items || [])
      if (!colRouteId && r.items?.[0]?.id) setColRouteId(r.items[0].id)
      if (!genRouteId && r.items?.[0]?.id) setGenRouteId(r.items[0].id)
      if (!selectedCollection && c.items?.length) {
        const withCaptures = c.items.find((item: CollectionItem) => item.completed_captures > 0)
        setSelectedCollection((withCaptures || c.items[0]).id)
      }
    } catch {
      // keep UI resilient
    }
  }

  useEffect(() => {
    loadAll()
    const id = setInterval(loadAll, 5000)
    return () => clearInterval(id)
  }, [])

  // Interactive CesiumJS Map on Routes tab
  useEffect(() => {
    if (tab !== 'routes' || !mapContainerRef.current || !window.Cesium || viewerRef.current) return
    const Cesium = window.Cesium
    const viewer = new Cesium.Viewer(mapContainerRef.current, {
      animation: false,
      baseLayerPicker: false,
      fullscreenButton: false,
      geocoder: false,
      homeButton: false,
      infoBox: false,
      sceneModePicker: false,
      selectionIndicator: false,
      timeline: false,
      navigationHelpButton: false,
      baseLayer: false,
    })
    viewer.imageryLayers.addImageryProvider(
      new Cesium.UrlTemplateImageryProvider({
        url: 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
        maximumLevel: 19,
      }),
    )
    viewer.camera.setView({
      destination: Cesium.Cartesian3.fromDegrees(-57.6789, -16.0715, 2200),
    })

    const handler = new Cesium.ScreenSpaceEventHandler(viewer.scene.canvas)
    handler.setInputAction((click: any) => {
      const cartesian = viewer.camera.pickEllipsoid(click.position, viewer.scene.globe.ellipsoid)
      if (!cartesian) return
      const carto = Cesium.Cartographic.fromCartesian(cartesian)
      const lat = Cesium.Math.toDegrees(carto.latitude).toFixed(6)
      const lon = Cesium.Math.toDegrees(carto.longitude).toFixed(6)
      setCoordsText((prev) => (prev.trim() ? `${prev.trim()}\n${lat},${lon}` : `${lat},${lon}`))
    }, Cesium.ScreenSpaceEventType.LEFT_CLICK)

    viewerRef.current = viewer
    return () => {
      handler.destroy()
      viewer.destroy()
      viewerRef.current = null
    }
  }, [tab])

  // Render preview points on Cesium map when coordsText changes
  useEffect(() => {
    const viewer = viewerRef.current
    const Cesium = window.Cesium
    if (!viewer || !Cesium) return
    viewer.entities.removeAll()
    const parsed = coordsText
      .split('\n')
      .map((l) => l.trim().split(',').map(Number))
      .filter((p) => p.length === 2 && !Number.isNaN(p[0]) && !Number.isNaN(p[1]))

    parsed.forEach(([lat, lon], idx) => {
      viewer.entities.add({
        position: Cesium.Cartesian3.fromDegrees(lon, lat, 10),
        point: { pixelSize: 10, color: Cesium.Color.CYAN },
        label: { text: `#${idx + 1}`, font: '12px sans-serif', pixelOffset: new Cesium.Cartesian2(0, -16) },
      })
    })
    if (parsed.length >= 2) {
      viewer.entities.add({
        polyline: {
          positions: parsed.map(([lat, lon]) => Cesium.Cartesian3.fromDegrees(lon, lat, 5)),
          width: 3,
          material: Cesium.Color.DEEPSKYBLUE,
        },
      })
    }
  }, [coordsText, tab])

  // Live WebSocket + progress details on Monitoring / Gallery
  useEffect(() => {
    if (!selectedCollection) return
    const fetchDetails = () => {
      fetch(`${API_BASE}/collections/${selectedCollection}/progress`)
        .then((r) => r.json())
        .then((d) => {
          setProgressPoints(d.points || [])
          setProgressEvents(d.events || [])
          setLatestCapture(d.latest_capture || null)
        })
        .catch(() => {})
      fetch(`${API_BASE}/collections/${selectedCollection}/captures?per_page=100`)
        .then((r) => r.json())
        .then((d) => setCaptures(d.items || []))
        .catch(() => {})
    }
    fetchDetails()

    let ws: WebSocket | null = null
    if (tab === 'monitoring') {
      try {
        ws = new WebSocket(`${WS_BASE}/collections/${selectedCollection}/ws`)
        ws.onmessage = () => {
          fetchDetails()
          loadAll()
        }
      } catch {
        // fallback to polling
      }
    }
    const timer = setInterval(fetchDetails, 1500)
    return () => {
      clearInterval(timer)
      ws?.close()
    }
  }, [selectedCollection, tab])

  const createManualRoute = async () => {
    const points = coordsText
      .split('\n')
      .map((l) => l.trim())
      .filter(Boolean)
      .map((l) => {
        const [lat, lon] = l.split(',').map(Number)
        return { latitude: lat, longitude: lon }
      })
    const res = await fetch(`${API_BASE}/routes`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ name: routeName || 'Rota Manual', points }),
    })
    const data = await res.json()
    setFeedback(`Rota criada: ${data.name} (${data.points_count} pontos)`)
    setRouteName('')
    loadAll()
  }

  const uploadRouteFile = async () => {
    if (!importFile) return
    const fd = new FormData()
    fd.append('name', importName || importFile.name)
    fd.append('file', importFile)
    const res = await fetch(`${API_BASE}/routes/import`, { method: 'POST', body: fd })
    const data = await res.json()
    setFeedback(res.ok ? `Importado ${data.name}: ${data.points_count} pontos` : `Erro: ${data.detail}`)
    setImportName('')
    setImportFile(null)
    loadAll()
  }

  const generateAutoPoints = async () => {
    if (!genRouteId) return
    const vertices = coordsText
      .split('\n')
      .map((l) => l.trim().split(',').map(Number))
      .filter((p) => p.length === 2 && !Number.isNaN(p[0]) && !Number.isNaN(p[1]))
    const res = await fetch(`${API_BASE}/routes/${genRouteId}/generate-points`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ mode: genMode, vertices, step_meters: genStep }),
    })
    const data = await res.json()
    setFeedback(res.ok ? `Gerados +${data.added_points} pontos` : `Erro: ${data.detail}`)
    loadAll()
  }

  const createCollection = async () => {
    if (!colRouteId) return
    const res = await fetch(`${API_BASE}/collections`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        name: colName || 'Coleção GeoCollector',
        route_id: colRouteId,
        provider: colProvider,
        camera_mode: colMode,
        camera_config: { altitude, distance, width, height, load_timeout_ms: 20000, stabilize_ms: stabilizeMs, max_retries: 3 },
      }),
    })
    const data = await res.json()
    setFeedback(res.ok ? `Coleção criada: ${data.name}` : `Erro: ${data.detail}`)
    if (data.id) setSelectedCollection(data.id)
    setColName('')
    loadAll()
  }

  const createCaceresGridRoute = async (stepMeters: number) => {
    const rRes = await fetch(`${API_BASE}/routes`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ name: `Cáceres MT - Grade ${stepMeters}m`, points: [] }),
    })
    const rData = await rRes.json()
    if (!rRes.ok) return
    const gRes = await fetch(`${API_BASE}/routes/${rData.id}/generate-points`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        mode: 'grid',
        bbox: [-16.095, -57.705, -16.045, -57.650],
        step_meters: stepMeters,
      }),
    })
    const gData = await gRes.json()
    setFeedback(`Rota Cáceres criada com ${gData.added_points} pontos (grade ${stepMeters}m)`)
    loadAll()
  }

  const actionCollection = async (id: string, action: 'start' | 'pause' | 'resume' | 'cancel') => {
    await fetch(`${API_BASE}/collections/${id}/${action}`, { method: 'POST' })
    setFeedback(`Ação '${action}' enviada para coleção`)
    loadAll()
  }

  const selectedRouteObj = routes.find((r) => r.id === colRouteId)
  const estImages = (selectedRouteObj?.points_count || 0) * 8
  const estStorageMb = ((estImages * 280) / 1024).toFixed(2)
  const totalStorageMb = (captures.reduce((acc, c) => acc + (c.size_bytes || 0), 0) / (1024 * 1024)).toFixed(2)

  return (
    <div style={{ maxWidth: 1280, margin: '0 auto', padding: 24 }}>
      <header style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: 20 }}>
        <div>
          <h1 style={{ margin: 0, fontSize: 24 }}>GeoCollector</h1>
          <p style={{ margin: 0, color: '#94a3b8', fontSize: 13 }}>
            Plataforma Independente de Coleta Geoespacial 3D (PostGIS + MinIO + CesiumJS + Playwright)
          </p>
        </div>
        <div style={{ display: 'flex', gap: 8 }}>
          {Object.entries(health).map(([k, v]) => (
            <span key={k} style={{ padding: '4px 10px', borderRadius: 999, fontSize: 12, background: v === 'ok' ? '#064e3b' : '#7f1d1d', color: v === 'ok' ? '#6ee7b7' : '#fecaca' }}>
              {k}: {v}
            </span>
          ))}
        </div>
      </header>

      {feedback && (
        <div style={{ marginBottom: 14, padding: '8px 12px', background: '#0c4a6e', borderRadius: 8, fontSize: 13, display: 'flex', justifyContent: 'space-between' }}>
          <span>{feedback}</span>
          <button onClick={() => setFeedback('')} style={{ background: 'none', border: 'none', color: '#bae6fd', cursor: 'pointer' }}>✕</button>
        </div>
      )}

      <nav style={{ display: 'flex', gap: 8, marginBottom: 20 }}>
        {(['dashboard', 'routes', 'collections', 'monitoring', 'gallery'] as Tab[]).map((t) => (
          <button
            key={t}
            onClick={() => setTab(t)}
            style={{
              padding: '8px 16px', borderRadius: 8, border: '1px solid #334155', cursor: 'pointer',
              background: tab === t ? '#0284c7' : '#1e293b', color: '#f8fafc', fontWeight: 600, textTransform: 'capitalize',
            }}
          >
            {t}
          </button>
        ))}
      </nav>

      {tab === 'dashboard' && (
        <div style={{ display: 'grid', gap: 16 }}>
          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(5, 1fr)', gap: 12 }}>
            <div style={cardStyle}><div style={labelStyle}>Rotas</div><div style={valStyle}>{routes.length}</div></div>
            <div style={cardStyle}><div style={labelStyle}>Coleções</div><div style={valStyle}>{collections.length}</div></div>
            <div style={cardStyle}><div style={labelStyle}>Capturas</div><div style={valStyle}>{collections.reduce((a, b) => a + b.completed_captures, 0)}</div></div>
            <div style={cardStyle}><div style={labelStyle}>Falhas</div><div style={valStyle}>{collections.reduce((a, b) => a + b.failed_captures, 0)}</div></div>
            <div style={cardStyle}><div style={labelStyle}>Workers Ativos</div><div style={valStyle}>{workers.length}</div></div>
          </div>
          <div style={cardStyle}>
            <h3 style={{ marginTop: 0 }}>Workers</h3>
            {workers.length === 0 ? <p style={{ color: '#94a3b8' }}>Nenhum worker registrado ainda.</p> : workers.map((w) => (
              <div key={w.id} style={{ fontSize: 13, padding: '6px 0', borderBottom: '1px solid #334155' }}>
                <strong>{w.hostname}</strong> • fila: {w.queue} • status: {w.status} • heartbeat: {new Date(w.last_heartbeat_at).toLocaleTimeString()}
              </div>
            ))}
          </div>
        </div>
      )}

      {tab === 'routes' && (
        <div style={{ display: 'grid', gridTemplateColumns: '1.2fr 1fr', gap: 16 }}>
          <div style={cardStyle}>
            <h3 style={{ marginTop: 0 }}>Mapa Interativo (clique para adicionar pontos)</h3>
            <div ref={mapContainerRef} style={{ width: '100%', height: 420, borderRadius: 8, overflow: 'hidden' }} />
          </div>
          <div style={{ display: 'grid', gap: 12 }}>
            <div style={cardStyle}>
              <h3 style={{ marginTop: 0 }}>Cadastro Manual / Sequência</h3>
              <input placeholder="Nome da rota" value={routeName} onChange={(e) => setRouteName(e.target.value)} style={inputStyle} />
              <textarea rows={4} value={coordsText} onChange={(e) => setCoordsText(e.target.value)} style={{ ...inputStyle, fontFamily: 'monospace' }} />
              <button onClick={createManualRoute} style={btnStyle}>Criar Rota</button>
            </div>
            <div style={cardStyle}>
              <h3 style={{ marginTop: 0 }}>Importar Arquivo (GeoJSON / KML / KMZ / CSV)</h3>
              <input placeholder="Nome da rota importada" value={importName} onChange={(e) => setImportName(e.target.value)} style={inputStyle} />
              <input type="file" accept=".geojson,.json,.kml,.kmz,.csv" onChange={(e) => setImportFile(e.target.files?.[0] || null)} style={{ marginBottom: 10 }} />
              <button onClick={uploadRouteFile} style={btnStyle}>Importar Rota</button>
            </div>
            <div style={cardStyle}>
              <h3 style={{ marginTop: 0 }}>Explorar Cáceres (MT) — Grade Automática</h3>
              <p style={{ fontSize: 12, color: '#94a3b8', marginTop: 0 }}>
                Gera uma malha de pontos cobrindo toda a área urbana de Cáceres (-16.095, -57.705 até -16.045, -57.650).
              </p>
              <div style={{ display: 'flex', gap: 8 }}>
                <button onClick={() => createCaceresGridRoute(1000)} style={btnStyle}>Grade 1km (~36 pts)</button>
                <button onClick={() => createCaceresGridRoute(500)} style={btnStyle}>Grade 500m (~132 pts)</button>
              </div>
            </div>
            <div style={cardStyle}>
              <h3 style={{ marginTop: 0 }}>Gerar Pontos Automáticos</h3>
              <select value={genRouteId} onChange={(e) => setGenRouteId(e.target.value)} style={inputStyle}>
                {routes.map((r) => <option key={r.id} value={r.id}>{r.name} ({r.points_count} pts)</option>)}
              </select>
              <div style={{ display: 'flex', gap: 8 }}>
                <select value={genMode} onChange={(e) => setGenMode(e.target.value as 'line' | 'polygon')} style={inputStyle}>
                  <option value="line">Ao longo da linha</option>
                  <option value="polygon">Dentro de polígono</option>
                </select>
                <input type="number" value={genStep} onChange={(e) => setGenStep(Number(e.target.value))} style={inputStyle} placeholder="Passo (m)" />
              </div>
              <button onClick={generateAutoPoints} style={btnStyle}>Gerar Pontos</button>
            </div>
          </div>
        </div>
      )}

      {tab === 'collections' && (
        <div style={cardStyle}>
          <h3 style={{ marginTop: 0 }}>Nova Coleção</h3>
          <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', gap: 12 }}>
            <div>
              <label style={labelStyle}>Nome</label>
              <input placeholder="Nome da coleção" value={colName} onChange={(e) => setColName(e.target.value)} style={inputStyle} />
              <label style={labelStyle}>Rota</label>
              <select value={colRouteId} onChange={(e) => setColRouteId(e.target.value)} style={inputStyle}>
                {routes.map((r) => <option key={r.id} value={r.id}>{r.name} ({r.points_count} pts)</option>)}
              </select>
              <label style={labelStyle}>Provedor 3D / Imagens</label>
              <select value={colProvider} onChange={(e) => setColProvider(e.target.value as any)} style={inputStyle}>
                <option value="cesium_osm">OpenStreetMap / Esri World Imagery (Autorizado)</option>
                <option value="google_3d_tiles">Google Photorealistic 3D Tiles (Opcional / Chave)</option>
              </select>
              <label style={labelStyle}>Modo de Câmera</label>
              <select value={colMode} onChange={(e) => setColMode(e.target.value as any)} style={inputStyle}>
                <option value="fixed">Fixed Position (8 perspectivas)</option>
                <option value="orbit">Orbit (ao redor do alvo)</option>
              </select>
            </div>
            <div>
              <label style={labelStyle}>Altitude (m) / Distância Orbit (m)</label>
              <div style={{ display: 'flex', gap: 8 }}>
                <input type="number" value={altitude} onChange={(e) => setAltitude(Number(e.target.value))} style={inputStyle} />
                <input type="number" value={distance} onChange={(e) => setDistance(Number(e.target.value))} style={inputStyle} />
              </div>
              <label style={labelStyle}>Resolução (Largura x Altura)</label>
              <div style={{ display: 'flex', gap: 8 }}>
                <input type="number" value={width} onChange={(e) => setWidth(Number(e.target.value))} style={inputStyle} />
                <input type="number" value={height} onChange={(e) => setHeight(Number(e.target.value))} style={inputStyle} />
              </div>
              <label style={labelStyle}>Estabilização (ms)</label>
              <input type="number" value={stabilizeMs} onChange={(e) => setStabilizeMs(Number(e.target.value))} style={inputStyle} />
              <div style={{ padding: 10, background: '#0f172a', borderRadius: 8, fontSize: 13 }}>
                Estimativa: <strong>{estImages} imagens</strong> (~{estStorageMb} MB)
              </div>
            </div>
          </div>
          <button onClick={createCollection} style={{ ...btnStyle, marginTop: 12 }}>Criar Coleção</button>
        </div>
      )}

      {tab === 'monitoring' && (
        <div style={{ display: 'grid', gap: 16 }}>
          <div style={cardStyle}>
            <h3 style={{ marginTop: 0 }}>Execuções (WebSocket em tempo real)</h3>
            {collections.map((c) => (
              <div key={c.id} style={{ padding: 12, borderBottom: '1px solid #334155', display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
                <div onClick={() => setSelectedCollection(c.id)} style={{ cursor: 'pointer' }}>
                  <strong>{c.name}</strong> — <span style={{ color: '#38bdf8' }}>{c.status}</span> ({c.completed_captures}/{c.total_expected_captures} • {c.progress_pct}%)
                </div>
                <div style={{ display: 'flex', gap: 6 }}>
                  <button onClick={() => actionCollection(c.id, 'start')} style={btnStyle}>Iniciar</button>
                  <button onClick={() => actionCollection(c.id, 'pause')} style={btnStyle}>Pausar</button>
                  <button onClick={() => actionCollection(c.id, 'resume')} style={btnStyle}>Retomar</button>
                  <button onClick={() => actionCollection(c.id, 'cancel')} style={{ ...btnStyle, background: '#dc2626' }}>Cancelar</button>
                </div>
              </div>
            ))}
          </div>
          <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr 1fr', gap: 16 }}>
            <div style={cardStyle}>
              <h4 style={{ marginTop: 0 }}>Visão ao Vivo do Bot (Última Foto)</h4>
              {latestCapture?.presigned_url ? (
                <div>
                  <img src={latestCapture.presigned_url} alt={latestCapture.angle_name} style={{ width: '100%', borderRadius: 8, border: '1px solid #38bdf8' }} />
                  <div style={{ fontSize: 12, marginTop: 8 }}>
                    <strong>{latestCapture.angle_name}</strong> ({latestCapture.heading}° / {latestCapture.pitch}°)
                    <div style={{ color: '#94a3b8' }}>
                      Coord: {latestCapture.latitude.toFixed(6)}, {latestCapture.longitude.toFixed(6)} • Alt: {latestCapture.altitude}m
                    </div>
                    <div style={{ color: '#64748b' }}>{new Date(latestCapture.captured_at).toLocaleTimeString()}</div>
                  </div>
                </div>
              ) : (
                <p style={{ fontSize: 13, color: '#94a3b8' }}>Aguardando a primeira foto ser capturada...</p>
              )}
            </div>
            <div style={cardStyle}>
              <h4 style={{ marginTop: 0 }}>Pontos da Coleção</h4>
              {progressPoints.map((pt) => (
                <div key={pt.id} style={{ fontSize: 12, padding: '6px 0', borderBottom: '1px solid #334155' }}>
                  #{pt.order} ({pt.latitude.toFixed(5)}, {pt.longitude.toFixed(5)}) — <strong>{pt.status}</strong> (tentativas: {pt.attempts})
                  {pt.last_error && <div style={{ color: '#fca5a5' }}>{pt.last_error}</div>}
                </div>
              ))}
            </div>
            <div style={cardStyle}>
              <h4 style={{ marginTop: 0 }}>Logs de Execução</h4>
              {progressEvents.map((ev) => (
                <div key={ev.id} style={{ fontSize: 12, padding: '6px 0', borderBottom: '1px solid #334155' }}>
                  <span style={{ color: '#38bdf8' }}>[{ev.event_type}]</span> {ev.message}
                </div>
              ))}
            </div>
          </div>
        </div>
      )}

      {tab === 'gallery' && (
        <div style={cardStyle}>
          <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
            <h3 style={{ marginTop: 0 }}>Galeria de Perspectivas ({captures.length} imagens • {totalStorageMb} MB)</h3>
            <select value={selectedCollection} onChange={(e) => setSelectedCollection(e.target.value)} style={{ ...inputStyle, width: 320, marginBottom: 0 }}>
              {collections.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
            </select>
          </div>
          {compareIds.length >= 2 && (
            <div style={{ display: 'grid', gridTemplateColumns: `repeat(${compareIds.length}, 1fr)`, gap: 12, marginTop: 14, padding: 12, background: '#0f172a', borderRadius: 8 }}>
              {captures.filter((c) => compareIds.includes(c.id)).map((cap) => (
                <div key={cap.id}>
                  {cap.presigned_url && <img src={cap.presigned_url} alt={cap.angle_name} style={{ width: '100%', borderRadius: 6 }} />}
                  <div style={{ fontSize: 12, marginTop: 4 }}><strong>{cap.angle_name}</strong> ({cap.heading}° / {cap.pitch}°)</div>
                </div>
              ))}
            </div>
          )}
          <div style={{ display: 'grid', gridTemplateColumns: 'repeat(4, 1fr)', gap: 12, marginTop: 16 }}>
            {captures.map((cap) => (
              <div key={cap.id} style={{ background: '#0f172a', padding: 8, borderRadius: 8, border: '1px solid #334155' }}>
                {cap.presigned_url ? (
                  <img src={cap.presigned_url} alt={cap.angle_name} style={{ width: '100%', borderRadius: 4 }} />
                ) : (
                  <div style={{ height: 120, display: 'grid', placeItems: 'center', color: '#64748b' }}>Sem URL</div>
                )}
                <div style={{ fontSize: 12, marginTop: 6 }}>
                  <strong>{cap.angle_name}</strong> ({cap.heading}° / {cap.pitch}°)
                  <div style={{ color: '#94a3b8' }}>{cap.latitude.toFixed(5)}, {cap.longitude.toFixed(5)}</div>
                  <div style={{ color: '#64748b' }}>{(cap.size_bytes / 1024).toFixed(1)} KB • {cap.sha256_hash.slice(0, 10)}...</div>
                  <div style={{ display: 'flex', gap: 8, marginTop: 6 }}>
                    {cap.presigned_url && <a href={cap.presigned_url} target="_blank" rel="noreferrer" style={{ color: '#38bdf8' }}>Download</a>}
                    <button
                      onClick={() => setCompareIds((prev) => prev.includes(cap.id) ? prev.filter((x) => x !== cap.id) : [...prev.slice(-3), cap.id])}
                      style={{ background: 'none', border: '1px solid #334155', color: '#e2e8f0', borderRadius: 4, fontSize: 11, cursor: 'pointer' }}
                    >
                      {compareIds.includes(cap.id) ? 'Remover comp.' : 'Comparar'}
                    </button>
                  </div>
                </div>
              </div>
            ))}
          </div>
        </div>
      )}
    </div>
  )
}

const cardStyle: React.CSSProperties = { background: '#1e293b', padding: 16, borderRadius: 12, border: '1px solid #334155' }
const labelStyle: React.CSSProperties = { fontSize: 12, color: '#94a3b8' }
const valStyle: React.CSSProperties = { fontSize: 28, fontWeight: 700, marginTop: 4 }
const inputStyle: React.CSSProperties = { display: 'block', width: '100%', padding: 8, marginBottom: 10, borderRadius: 6, border: '1px solid #475569', background: '#0f172a', color: '#f8fafc', boxSizing: 'border-box' }
const btnStyle: React.CSSProperties = { padding: '8px 14px', borderRadius: 6, border: 'none', background: '#0284c7', color: '#fff', cursor: 'pointer', fontWeight: 600 }
