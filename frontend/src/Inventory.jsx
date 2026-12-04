import { useEffect, useState } from 'react'
import { api, errorMessage } from './api'
import { listProducts } from './catalogApi'
import StockLines, { stockPayload } from './StockLines'

const titles = { stock: 'Inventario general', movimientos: 'Historial de movimientos', unidades: 'Números de serie' }

function InventoryList({ view, isAdmin, revision }) {
  const [result, setResult] = useState(null)
  const [error, setError] = useState('')
  const [filter, setFilter] = useState('')
  const [query, setQuery] = useState({ page: 1, value: '' })
  const [value, setValue] = useState(null)

  useEffect(() => {
    const request = new AbortController()
    const { page, value } = query
    const load = view === 'stock'
      ? listProducts({ page, ...(value ? { q: value } : {}) }, request.signal)
      : api.get(`/api/inventario/${view}`, { params: {
        page, ...(value ? { [view === 'unidades' ? 'serie' : 'producto_id']: value } : {}),
      }, signal: request.signal }).then((response) => response.data)
    load.then((data) => { if (!request.signal.aborted) setResult(data) })
      .catch((failure) => { if (!request.signal.aborted) setError(errorMessage(failure)) })
    return () => request.abort()
  }, [query, view, revision])

  useEffect(() => {
    if (!isAdmin || view !== 'stock') return
    const request = new AbortController()
    api.get('/api/inventario/valoracion', { signal: request.signal })
      .then(({ data }) => { if (!request.signal.aborted) setValue(data.valor) })
      .catch((failure) => { if (!request.signal.aborted) setError(errorMessage(failure)) })
    return () => request.abort()
  }, [isAdmin, view, revision])

  function changeQuery(next) {
    setResult(null)
    setError('')
    setQuery(next)
  }

  const columns = view === 'stock'
    ? ['Producto', 'Modelo', 'Categoría', 'Marca', 'Disponible', 'Mínimo', 'Estado']
    : view === 'unidades'
      ? ['Producto', 'Serie', 'Estado', 'Fecha', ...(isAdmin ? ['Costo BOB'] : [])]
      : ['Producto', 'Tipo', 'Cantidad', 'Anterior', 'Posterior', 'Serie', 'Usuario', 'Origen', 'Fecha', ...(isAdmin ? ['Motivo'] : [])]
  const time = new Intl.DateTimeFormat('es-BO', { dateStyle: 'short', timeStyle: 'short', timeZone: 'America/La_Paz' })

  function cells(item) {
    const product = `${item.nombre} · ${item.sku}`
    if (view === 'stock') return [
      product, item.modelo, item.categoria.nombre, item.marca.nombre, item.stock_actual, item.stock_minimo,
      item.stock_actual === 0 ? 'Agotado' : item.stock_actual <= item.stock_minimo ? 'Stock bajo' : 'Disponible',
    ]
    const date = item.registrado_en ? time.format(new Date(item.registrado_en)) : '—'
    if (view === 'unidades') return [product, item.serie, item.estado, date, ...(isAdmin ? [item.costo_adquisicion] : [])]
    return [product, item.tipo, item.cantidad, item.stock_anterior, item.stock_posterior, item.serie, item.usuario_id,
      item.detalle_compra_id ? `Detalle #${item.detalle_compra_id}` : item.referencia ?? 'Inventario', date, ...(isAdmin ? [item.motivo] : [])]
  }

  return <section className="catalog-panel">
    <div className="d-flex flex-wrap justify-content-between gap-2">
      <h2 className="h5">{titles[view]}</h2>{value !== null && <strong>Valoración BOB {value}</strong>}
    </div>
    <form className="row g-2 align-items-end mb-3" onSubmit={(event) => { event.preventDefault(); changeQuery({ page: 1, value: filter.trim() }) }}>
      <label className="col-md">{view === 'stock' ? 'Nombre, modelo, SKU o código' : view === 'unidades' ? 'Número de serie exacto' : 'Identificador del producto'}
        <input className="form-control" value={filter} type={view === 'movimientos' ? 'number' : 'text'} min="1" onChange={(event) => setFilter(event.target.value)} />
      </label>
      <div className="col-auto"><button className="btn btn-outline-primary">Buscar</button></div>
    </form>
    {error && <p className="alert alert-danger" role="alert">{error}</p>}
    {!result && !error && <p role="status">Cargando inventario…</p>}
    {result && <>
      <div className="table-responsive"><table className="table align-middle">
        <thead><tr>{columns.map((column) => <th key={column}>{column}</th>)}</tr></thead>
        <tbody>{result.data.map((item) => <tr key={item.id}>{cells(item).map((cell, index) => <td key={columns[index]}>
          {view === 'stock' && index === 6
            ? <span className={item.stock_actual === 0 ? 'text-danger' : item.stock_actual <= item.stock_minimo ? 'text-warning-emphasis' : 'text-success'}>{cell}</span>
            : cell ?? '—'}
        </td>)}</tr>)}</tbody>
      </table></div>
      {!result.data.length && <p>No se encontraron registros.</p>}
      {(result.meta?.last_page ?? result.last_page) > 1 && <div className="d-flex gap-2">
        <button className="btn btn-outline-secondary btn-sm" disabled={query.page === 1} onClick={() => changeQuery({ ...query, page: query.page - 1 })}>Anterior</button>
        <span>Página {query.page}</span>
        <button className="btn btn-outline-secondary btn-sm" disabled={query.page >= (result.meta?.last_page ?? result.last_page)} onClick={() => changeQuery({ ...query, page: query.page + 1 })}>Siguiente</button>
      </div>}
    </>}
  </section>
}

function InitialImport({ onSuccess }) {
  const [file, setFile] = useState(null)
  const [preview, setPreview] = useState(null)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)

  async function send(confirm) {
    setBusy(true)
    setError('')
    try {
      const body = new FormData()
      body.append('archivo', file)
      if (confirm) {
        body.append('confirmar', '1')
        body.append('digest', preview.digest)
      }
      const { data } = await api.post(`/api/inventario/${confirm ? 'importar' : 'vista-previa'}`, body, { timeout: 60000 })
      if (confirm) onSuccess(`Filas de inventario registradas: ${data.importados}.`)
      else setPreview(data)
    } catch (failure) {
      setPreview(null)
      setError(errorMessage(failure))
    } finally {
      setBusy(false)
    }
  }

  async function template() {
    try {
      const { data } = await api.get('/api/inventario/plantilla', { responseType: 'blob' })
      const url = URL.createObjectURL(data)
      const link = document.createElement('a')
      link.href = url
      link.download = 'inventario-inicial.xlsx'
      link.click()
      setTimeout(() => URL.revokeObjectURL(url), 1000)
    } catch (failure) {
      setError(errorMessage(failure))
    }
  }

  return <section className="catalog-panel mt-3">
    <h2 className="h5">Importar inventario inicial</h2>
    <button className="btn btn-outline-secondary btn-sm mb-2" onClick={template}>Descargar plantilla XLSX</button>
    <label className="d-block">Archivo XLSX<input className="form-control" type="file" accept=".xlsx" disabled={busy}
      onChange={(event) => { setFile(event.target.files[0] ?? null); setPreview(null) }} /></label>
    <button className="btn btn-outline-primary mt-2" disabled={!file || busy} onClick={() => send(false)}>Ver vista previa</button>
    {busy && <p role="status">Procesando archivo…</p>}
    {error && <p className="alert alert-danger mt-2" role="alert">{error}</p>}
    {preview && <div className="mt-3 table-responsive">
      <table className="table"><thead><tr><th>Fila</th><th>SKU</th><th>Cantidad</th><th>Resultado</th></tr></thead>
        <tbody>{preview.filas.map((row) => <tr key={row.fila}><td>{row.fila}</td><td>{row.sku}</td><td>{row.cantidad}</td>
          <td>{row.errores.join(' ') || 'Válida'}</td></tr>)}</tbody>
      </table>
      {preview.digest && <button className="btn btn-primary" disabled={busy} onClick={() => send(true)}>Confirmar importación</button>}
    </div>}
  </section>
}

function InventoryOperation({ initial, onSuccess }) {
  const [lines, setLines] = useState([])
  const [type, setType] = useState('AJUSTE_ENTRADA')
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const costs = initial || type === 'AJUSTE_ENTRADA'

  async function submit(event) {
    event.preventDefault()
    const fields = new FormData(event.currentTarget)
    setBusy(true)
    setError('')
    try {
      await api.post(initial ? '/api/inventario/inicial' : '/api/inventario/ajustes', {
        lineas: stockPayload(lines, costs), ...(!initial ? { tipo: type, motivo: fields.get('motivo') } : {}),
      })
      onSuccess(initial ? 'Inventario inicial registrado.' : 'Ajuste registrado.')
    } catch (failure) {
      setError(errorMessage(failure))
    } finally {
      setBusy(false)
    }
  }

  return <>
    <section className="catalog-panel">
      <h2 className="h5">{initial ? 'Inventario inicial' : 'Ajuste de inventario'}</h2>
      <form onSubmit={submit}>
        {!initial && <div className="row g-2 mb-3">
          <label className="col-md-4">Tipo de ajuste<select className="form-select" value={type} disabled={busy}
            onChange={(event) => { setType(event.target.value); setLines([]) }}><option value="AJUSTE_ENTRADA">Entrada</option><option value="AJUSTE_SALIDA">Salida</option></select></label>
          <label className="col-md">Motivo<input className="form-control" name="motivo" maxLength={1000} disabled={busy} required /></label>
        </div>}
        <StockLines lines={lines} onChange={setLines} costs={costs} isAdmin disabled={busy} />
        {error && <p className="alert alert-danger" role="alert">{error}</p>}
        <button className="btn btn-primary" disabled={busy || lines.length === 0}>{initial ? 'Confirmar inventario inicial' : 'Confirmar ajuste'}</button>
      </form>
    </section>
    {initial && <InitialImport onSuccess={onSuccess} />}
  </>
}

export default function Inventory({ isAdmin }) {
  const [view, setView] = useState('stock')
  const [notice, setNotice] = useState('')
  const [revision, setRevision] = useState(0)
  const tabs = { ...titles, ...(isAdmin ? { inicial: 'Inventario inicial', ajustes: 'Ajustes' } : {}) }
  const current = !isAdmin && !Object.hasOwn(titles, view) ? 'stock' : view

  function saved(message) {
    setNotice(message)
    setView('stock')
    setRevision((value) => value + 1)
  }

  return <>
    <h1 className="mb-3">Inventario</h1>
    <nav className="d-flex flex-wrap gap-2 mb-3" aria-label="Secciones de inventario">
      {Object.entries(tabs).map(([key, label]) => <button className={key === current ? 'btn btn-primary' : 'btn btn-outline-secondary'}
        key={key} aria-pressed={key === current} onClick={() => { setView(key); setNotice('') }}>{label}</button>)}
    </nav>
    {notice && <p className="alert alert-success" role="status">{notice}</p>}
    {Object.hasOwn(titles, current)
      ? <InventoryList key={current} view={current} isAdmin={isAdmin} revision={revision} />
      : <InventoryOperation key={current} initial={current === 'inicial'} onSuccess={saved} />}
  </>
}
