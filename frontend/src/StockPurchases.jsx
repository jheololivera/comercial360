import { useEffect, useRef, useState } from 'react'
import StockLines, { loadStockLines, stockPayload } from './StockLines'
import { api, errorMessage } from './api'

function today() {
  return new Intl.DateTimeFormat('sv-SE', { timeZone: 'America/La_Paz' }).format(new Date())
}

export default function StockPurchases({ isAdmin }) {
  const [list, setList] = useState(null)
  const [suppliers, setSuppliers] = useState([])
  const [selected, setSelected] = useState(null)
  const [editing, setEditing] = useState(false)
  const [lines, setLines] = useState([])
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [action, setAction] = useState('')
  const [page, setPage] = useState(1)
  const [revision, setRevision] = useState(0)
  const inFlight = useRef(false)

  useEffect(() => {
    const controller = new AbortController()
    Promise.all([
      api.get('/api/compras', { params: { page }, signal: controller.signal }),
      api.get('/api/proveedores/opciones', { signal: controller.signal }),
    ]).then(([purchases, options]) => {
      if (controller.signal.aborted) return
      setList(purchases.data)
      setSuppliers(options.data.data)
    }).catch((failure) => { if (!controller.signal.aborted) setError(errorMessage(failure)) })
    return () => controller.abort()
  }, [page, revision])

  async function run(callback) {
    if (inFlight.current) return
    inFlight.current = true
    setBusy(true)
    setError('')
    try {
      await callback()
    } catch (failure) {
      setError(errorMessage(failure))
    } finally {
      inFlight.current = false
      setBusy(false)
    }
  }

  async function view(id) {
    await run(async () => {
      const { data } = await api.get(`/api/compras/${id}`)
      setSelected(data.data)
    })
  }

  function edit(purchase) {
    setSelected(purchase)
    setLines(loadStockLines(purchase.lineas ?? []))
    setEditing(true)
    setError('')
  }

  function save(event) {
    event.preventDefault()
    const fields = Object.fromEntries(new FormData(event.currentTarget))
    run(async () => {
      const body = { ...fields, lineas: stockPayload(lines, isAdmin) }
      const response = selected.id ? await api.patch(`/api/compras/${selected.id}`, body) : await api.post('/api/compras', body)
      setSelected(response.data.data)
      setEditing(false)
      setRevision((value) => value + 1)
    })
  }

  function transition(event) {
    event.preventDefault()
    const fields = Object.fromEntries(new FormData(event.currentTarget))
    run(async () => {
      const { data } = await api.post(`/api/compras/${selected.id}/${action}`, fields)
      setSelected(data.data)
      setAction('')
      setRevision((value) => value + 1)
    })
  }

  return (
    <>
      <div className="d-flex justify-content-between gap-2 flex-wrap mb-4">
        <h1>{isAdmin ? 'Compras' : 'Recepción de mercadería'}</h1>
        {!selected && <button className="btn btn-primary" onClick={() => edit({})}>{isAdmin ? 'Nueva compra' : 'Nueva recepción'}</button>}
        {selected && <button className="btn btn-outline-secondary" disabled={busy}
          onClick={() => { setSelected(null); setEditing(false); setAction(''); setError('') }}>Volver a la lista</button>}
      </div>
      {error && <p className="alert alert-danger" role="alert">{error}</p>}
      {!selected && !list && !error && <p role="status">Cargando registros…</p>}
      {!selected && list && <section className="catalog-panel table-responsive">
        <table className="table align-middle"><thead><tr><th>Número</th><th>Fecha</th><th>Proveedor</th><th>Estado</th>{isAdmin && <th>Total BOB</th>}<th>Acción</th></tr></thead>
          <tbody>{list.data.map((item) => <tr key={item.id}><td>{item.id}</td><td>{item.fecha}</td><td>{item.proveedor}</td><td>{item.estado}</td>
            {isAdmin && <td>{item.total ?? 'Pendiente'}</td>}<td><button className="btn btn-outline-secondary btn-sm" disabled={busy} onClick={() => view(item.id)}>Ver detalle</button></td></tr>)}</tbody>
        </table>
        {!list.data.length && <p>No hay registros.</p>}
        {list.meta.last_page > 1 && <div className="d-flex flex-wrap gap-2 align-items-center">
          <button className="btn btn-outline-secondary btn-sm" disabled={page <= 1} onClick={() => setPage(page - 1)}>Anterior</button>
          <span>Página {page} de {list.meta.last_page}</span>
          <button className="btn btn-outline-secondary btn-sm" disabled={page >= list.meta.last_page} onClick={() => setPage(page + 1)}>Siguiente</button>
        </div>}
      </section>}
      {selected && editing && <section className="catalog-panel">
        <h2 className="h5">{isAdmin ? 'Datos de la compra' : 'Recepción física'}</h2>
        <form onSubmit={save}>
          <fieldset className="row g-3 mb-3" disabled={busy}>
            <label className="col-md-4">Proveedor<select className="form-select" name="proveedor_id" defaultValue={selected.proveedor_id ?? ''} required>
              <option value="" disabled>Selecciona un proveedor</option>
              {suppliers.map((item) => <option key={item.id} value={item.id}>{item.nombre}</option>)}
            </select></label>
            <label className="col-md-4">Fecha<input className="form-control" name="fecha" type="date" defaultValue={selected.fecha ?? today()} required /></label>
            <label className="col-md-4">Comprobante externo<input className="form-control" name="comprobante" defaultValue={selected.comprobante ?? ''} maxLength={120} /></label>
            <label className="col-12">Observaciones<textarea className="form-control" name="observaciones" defaultValue={selected.observaciones ?? ''} maxLength={2000} /></label>
          </fieldset>
          <StockLines lines={lines} onChange={setLines} costs={isAdmin} isAdmin={isAdmin} disabled={busy} />
          <button className="btn btn-primary" disabled={busy || !lines.length}>{busy ? 'Guardando…' : 'Guardar borrador'}</button>
        </form>
      </section>}
      {selected?.id && !editing && <section className="catalog-panel">
        <h2 className="h5">Registro #{selected.id} · {selected.estado}</h2>
        <p>{selected.proveedor} · {selected.fecha}</p>
        {selected.comprobante && <p>Comprobante {selected.comprobante}</p>}
        {selected.observaciones && <p className="text-break">{selected.observaciones}</p>}
        {selected.motivo_anulacion && <p>Motivo de anulación {selected.motivo_anulacion}</p>}
        <div className="table-responsive"><table className="table"><thead><tr><th>Producto</th><th>Cantidad</th><th>Series</th>{isAdmin && <><th>Costo unitario</th><th>Subtotal</th></>}</tr></thead>
          <tbody>{selected.lineas.map((line) => <tr key={line.producto_id}><td>{line.nombre}</td><td>{line.cantidad}</td><td>{line.series.join(', ') || '—'}</td>
            {isAdmin && <><td>{line.costo_unitario ?? 'Pendiente'}</td><td>{line.subtotal ?? '—'}</td></>}</tr>)}</tbody>
        </table></div>
        {isAdmin && <p><strong>Total BOB {selected.total ?? 'Pendiente'}</strong></p>}
        <div className="d-flex flex-wrap gap-2">
          {selected.editable && <button className="btn btn-outline-primary" onClick={() => edit(selected)}>Editar borrador</button>}
          {isAdmin && selected.estado === 'BORRADOR' && selected.total !== null && <button className="btn btn-primary" onClick={() => setAction('confirmar')}>Confirmar compra</button>}
          {isAdmin && selected.estado === 'CONFIRMADA' && <button className="btn btn-outline-danger" onClick={() => setAction('anular')}>Anular compra</button>}
        </div>
        {action && <form className="alert alert-warning mt-3" onSubmit={transition}>
          {action === 'anular' ? <label className="d-block mb-2">Motivo de anulación<textarea className="form-control" name="motivo" maxLength={1000} required /></label>
            : <p>Al confirmar se registrarán las entradas de inventario y sus costos.</p>}
          <button className="btn btn-primary me-2" disabled={busy}>{action === 'anular' ? 'Confirmar anulación' : 'Registrar entrada'}</button>
          <button className="btn btn-outline-secondary" type="button" disabled={busy} onClick={() => setAction('')}>Cancelar</button>
        </form>}
      </section>}
    </>
  )
}
