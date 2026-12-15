import { useEffect, useState } from 'react'

const API_BASE = (import.meta.env.VITE_API_BASE_URL || 'http://localhost:8300') + '/api/v1'

type Tab = 'dashboard' | 'routes' | 'collections' | 'monitoring' | 'gallery'

interface RouteItem {
  id: string
  name: string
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
  angle_name: string
  heading: number
  pitch: number
  altitude: number
  latitude: number
  longitude: number
  size_bytes: number
  presigned_url: string | null
  captured_at: string
}

export default function App() {
  const [tab, setTab] = useState<Tab>('dashboard')
  const [health, setHealth] = useState<Record<string, string>>({})
  const [routes, setRoutes] = useState<RouteItem[]>([])
  const [collections, setCollections] = useState<CollectionItem[]>([])
  const [workers, setWorkers] = useState<{ hostname: string; queue: string; status: string }[]>([])
  const [selectedCollection, setSelectedCollection] = useState<string>('')
  const [captures, setCaptures] = useState<CaptureItem[]>([])

  const [routeName, setRouteName] = useState('')
  const [coordsText, setCoordsText] = useState('-15.6014,-56.0979\n-15.6020,-56.0985\n-15.6028,-56.0991')
  const [colName, setColName] = useState('')
  const [colRouteId, setColRouteId] = useState('')
  const [colMode, setColMode] = useState<'fixed' | 'orbit'>('fixed')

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
      if (!selectedCollection && c.items?.[0]?.id) setSelectedCollection(c.items[0].id)
    } catch {
      // keep UI resilient while backend starts
    }
  }

  useEffect(() => {
    loadAll()
    const id = setInterval(loadAll, 5000)
    return () => clearInterval(id)
  }, [])

  useEffect(() => {
    if (!selectedCollection) return
    fetch(`${API_BASE}/collections/${selectedCollection}/captures`)
      .then((r) => r.json())
      .then((d) => setCaptures(d.items || []))
      .catch(() => {})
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
    await fetch(`${API_BASE}/routes`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ name: routeName || 'Rota Manual', points }),
    })
    setRouteName('')
    loadAll()
  }

  const createCollection = async () => {
    if (!colRouteId) return
    await fetch(`${API_BASE}/collections`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        name: colName || 'Coleção GeoCollector',
        route_id: colRouteId,
        provider: 'cesium_osm',
        camera_mode: colMode,
      }),
    })
    setColName('')
    loadAll()
  }

  const actionCollection = async (id: string, action: 'start' | 'pause' | 'resume' | 'cancel') => {
    await fetch(`${API_BASE}/collections/${id}/${action}`, { method: 'POST' })
    loadAll()
  }

  return (
    <div style={{ maxWidth: 1200, margin: '0 auto', padding: 24 }}>
      <header style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', marginBottom: 24 }}>
        <div>
          <h1 style={{ margin: 0, fontSize: 24 }}>GeoCollector</h1>
          <p style={{ margin: 0, color: '#94a3b8', fontSize: 13 }}>
            Plataforma Independente de Coleta Geoespacial 3D (PostGIS + MinIO + CesiumJS + Playwright)
          </p>
        </div>
        <div style={{ display: 'flex', gap: 8 }}>
          {Object.entries(health).map(([k, v]) => (
            <span
              key={k}
              style={{
                padding: '4px 10px',
                borderRadius: 999,
                fontSize: 12,
                background: v === 'ok' ? '#064e3b' : '#7f1d1d',
                color: v === 'ok' ? '#6ee7b7' : '#fecaca',
              }}
            >
              {k}: {v}
            </span>
          ))}
        </div>
      </header>

      <nav style={{ display: 'flex', gap: 8, marginBottom: 20 }}>
        {(['dashboard', 'routes', 'collections', 'monitoring', 'gallery'] as Tab[]).map((t) => (
          <button
            key={t}
            onClick={() => setTab(t)}
            style={{
              padding: '8px 16px',
              borderRadius: 8,
              border: '1px solid #334155',
              cursor: 'pointer',
              background: tab === t ? '#0284c7' : '#1e293b',
              color: '#f8fafc',
              fontWeight: 600,
              textTransform: 'capitalize',
            }}
          >
            {t}
          </button>
        ))}
      </nav>

      {tab === 'dashboard' && (
        <div style={{ display: 'grid', gridTemplateColumns: 'repeat(4, 1fr)', gap: 16 }}>
          <div style={cardStyle}><div style={labelStyle}>Rotas</div><div style={valStyle}>{routes.length}</div></div>
          <div style={cardStyle}><div style={labelStyle}>Coleções</div><div style={valStyle}>{collections.length}</div></div>
          <div style={cardStyle}>
            <div style={labelStyle}>Capturas Concluídas</div>
            <div style={valStyle}>{collections.reduce((a, b) => a + b.completed_captures, 0)}</div>
          </div>
          <div style={cardStyle}><div style={labelStyle}>Workers Online</div><div style={valStyle}>{workers.length}</div></div>
        </div>
      )}

      {tab === 'routes' && (
        <div style={cardStyle}>
          <h3>Nova Rota Manual</h3>
          <input
            placeholder="Nome da rota"
            value={routeName}
            onChange={(e) => setRouteName(e.target.value)}
            style={inputStyle}
          />
          <textarea
            rows={4}
            value={coordsText}
            onChange={(e) => setCoordsText(e.target.value)}
            style={{ ...inputStyle, fontFamily: 'monospace' }}
          />
          <button onClick={createManualRoute} style={btnStyle}>Criar Rota</button>
          <ul style={{ marginTop: 16 }}>
            {routes.map((r) => (
              <li key={r.id}>{r.name} ({r.source_format}) — {r.points_count} pontos</li>
            ))}
          </ul>
        </div>
      )}

      {tab === 'collections' && (
        <div style={cardStyle}>
          <h3>Nova Coleção</h3>
          <input placeholder="Nome da coleção" value={colName} onChange={(e) => setColName(e.target.value)} style={inputStyle} />
          <select value={colRouteId} onChange={(e) => setColRouteId(e.target.value)} style={inputStyle}>
            {routes.map((r) => <option key={r.id} value={r.id}>{r.name} ({r.points_count} pts)</option>)}
          </select>
          <select value={colMode} onChange={(e) => setColMode(e.target.value as 'fixed' | 'orbit')} style={inputStyle}>
            <option value="fixed">Fixed Position (8 ângulos)</option>
            <option value="orbit">Orbit (ao redor do ponto)</option>
          </select>
          <button onClick={createCollection} style={btnStyle}>Criar Coleção</button>
        </div>
      )}

      {tab === 'monitoring' && (
        <div style={cardStyle}>
          <h3>Execuções</h3>
          {collections.map((c) => (
            <div key={c.id} style={{ padding: 12, borderBottom: '1px solid #334155', display: 'flex', justifyContent: 'space-between', alignItems: 'center' }}>
              <div>
                <strong>{c.name}</strong> — <span style={{ color: '#38bdf8' }}>{c.status}</span> ({c.completed_captures}/{c.total_expected_captures} • {c.progress_pct}%)
              </div>
              <div style={{ display: 'flex', gap: 6 }}>
                <button onClick={() => actionCollection(c.id, 'start')} style={btnStyle}>Iniciar</button>
                <button onClick={() => actionCollection(c.id, 'pause')} style={btnStyle}>Pausar</button>
                <button onClick={() => actionCollection(c.id, 'resume')} style={btnStyle}>Retomar</button>
                <button onClick={() => actionCollection(c.id, 'cancel')} style={btnStyle}>Cancelar</button>
              </div>
            </div>
          ))}
        </div>
      )}

      {tab === 'gallery' && (
        <div style={cardStyle}>
          <h3>Galeria de Perspectivas</h3>
          <select value={selectedCollection} onChange={(e) => setSelectedCollection(e.target.value)} style={inputStyle}>
            {collections.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
          </select>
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
