import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router'
import { api, errorMessage } from './api'
import VentaNota from './VentaNota'

const date = new Intl.DateTimeFormat('es-BO', { dateStyle: 'short', timeStyle: 'short', timeZone: 'America/La_Paz' })

export default function Ventas({ isAdmin }) {
  const [searchParams, setSearchParams] = useSearchParams()
  const ventaId = searchParams.get('venta')
  const viewingDetail = /^[1-9]\d*$/.test(ventaId ?? '')
  const [filter, setFilter] = useState({ page: 1 })
  const [list, setList] = useState(null)
  const [selected, setSelected] = useState(null)
  const [action, setAction] = useState('')
  const [showNote, setShowNote] = useState(false)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [revision, setRevision] = useState(0)

  useEffect(() => {
    if (viewingDetail) return
    const request = new AbortController()
    api.get('/api/ventas', { params: filter, signal: request.signal })
      .then(({ data }) => { if (!request.signal.aborted) setList(data) })
      .catch((failure) => { if (!request.signal.aborted) setError(errorMessage(failure)) })
    return () => request.abort()
  }, [filter, revision, viewingDetail])

  useEffect(() => {
    setSelected(null)
    setError('')
    setAction('')
    setShowNote(false)
    if (!viewingDetail) return
    const request = new AbortController()
    api.get(`/api/ventas/${ventaId}`, { signal: request.signal })
      .then(({ data }) => { if (!request.signal.aborted) setSelected(data.data) })
      .catch((failure) => { if (!request.signal.aborted) setError(errorMessage(failure)) })
    return () => request.abort()
  }, [ventaId, viewingDetail])

  function open(item) {
    setSelected(null)
    setError('')
    setSearchParams({ venta: item.id })
  }

  async function submit(event) {
    event.preventDefault()
    const body = { ...Object.fromEntries(new FormData(event.currentTarget)), confirmar: true }
    setBusy(true)
    setError('')
    try {
      const { data } = await api.post(`/api/ventas/${selected.id}/${action}`, body)
      setSelected(data.data); setAction(''); setRevision((n) => n + 1); setShowNote(false)
    } catch (failure) {
      setError(errorMessage(failure))
    } finally {
      setBusy(false)
    }
  }

  return <>
    <div className="d-flex justify-content-between align-items-center mb-3 gap-2">
      <h1>Historial de ventas</h1>
      {ventaId && <button className="btn btn-outline-secondary" disabled={busy} onClick={() => { setSearchParams({}, { replace: true }); setSelected(null); setError(''); setAction(''); setShowNote(false) }}>Volver al historial</button>}
    </div>
    {error && <p className="alert alert-danger" role="alert">{error}</p>}
    {!selected && viewingDetail && !error && <p role="status">Cargando venta…</p>}
    {!selected && !viewingDetail && <>
      <form className="catalog-panel mb-3" onSubmit={(event) => {
        event.preventDefault()
        const values = Object.fromEntries([...new FormData(event.currentTarget)].filter(([, value]) => value))
        setFilter({ ...values, page: 1 }); setList(null); setError('')
      }}>
        <div className="row g-2">
          <label className="col-md-4">Número de venta<input className="form-control" name="numero" /></label>
          <label className="col-md-4">Cliente<input className="form-control" name="cliente" /></label>
          {isAdmin && <label className="col-md-4">Vendedor<input className="form-control" name="vendedor" /></label>}
          <label className="col-md-4">Desde<input className="form-control" type="date" name="desde" /></label>
          <label className="col-md-4">Hasta<input className="form-control" type="date" name="hasta" /></label>
          <label className="col-md-4">Estado<select className="form-select" name="estado"><option value="">Todos</option>
            <option value="CONFIRMADA">Confirmada</option><option value="ANULADA">Anulada</option></select></label>
        </div>
        <button className="btn btn-outline-primary mt-2">Filtrar ventas</button>
      </form>
      {!list && !error && <p role="status">Cargando ventas…</p>}
      {list && <div className="catalog-panel table-responsive">
        <table className="table"><thead><tr><th>Número</th><th>Fecha</th><th>Cliente</th><th>Vendedor</th><th>Pago</th><th>Total</th><th>Estado</th><th>Acciones</th></tr></thead>
          <tbody>{list.data.map((item) => <tr key={item.id}>
            <td>{item.numero}</td><td>{date.format(new Date(item.fecha))}</td><td>{item.cliente.nombre}</td>
            <td>{item.vendedor}</td><td>{item.pago.metodo}</td><td>{item.moneda} {item.total}</td><td>{item.estado}</td>
            <td><button className="btn btn-sm btn-outline-secondary text-nowrap" onClick={() => open(item)} disabled={busy}>Ver venta</button></td>
          </tr>)}</tbody>
        </table>
        {!list.data.length && <p>No se encontraron ventas.</p>}
        {list.meta.last_page > 1 && <div className="d-flex gap-2">
          <button className="btn btn-sm btn-outline-secondary" disabled={filter.page === 1} onClick={() => setFilter({ ...filter, page: filter.page - 1 })}>Anterior</button>
          <span>Página {filter.page}</span>
          <button className="btn btn-sm btn-outline-secondary" disabled={filter.page >= list.meta.last_page} onClick={() => setFilter({ ...filter, page: filter.page + 1 })}>Siguiente</button>
        </div>}
      </div>}
    </>}
    {selected && <section className="catalog-panel">
      <h2 className="h5">{selected.numero} · {selected.estado}</h2>
      <p>{date.format(new Date(selected.fecha))} · {selected.cliente.nombre} · {selected.vendedor}</p>
      <div className="table-responsive"><table className="table">
        <thead><tr><th>Producto</th><th>Series</th><th>Cantidad</th><th>Precio</th><th>Subtotal</th>{isAdmin && <th>Costo histórico</th>}</tr></thead>
        <tbody>{selected.lineas.map((line) => <tr key={line.sku}>
          <td>{line.nombre} {line.modelo}</td><td>{line.series.join(', ') || '—'}</td><td>{line.cantidad}</td>
          <td>{line.precio_unitario}</td><td>{line.subtotal}</td>{isAdmin && <td>{line.costo_total}</td>}
        </tr>)}</tbody>
      </table></div>
      <p><strong>{selected.moneda} {selected.total}</strong> · {selected.pago.metodo}{selected.pago.cambio !== null ? ` · Cambio ${selected.pago.cambio}` : ''}</p>
      {isAdmin && <p>Ganancia bruta: {selected.moneda} {selected.ganancia_bruta}</p>}
      {selected.estado === 'ANULADA' && <p>Reversión contable: {selected.moneda} {selected.importe_revertido}.{' '}
        {selected.reembolsado_en ? `Reembolso registrado: ${selected.metodo_reembolso} ${selected.importe_reembolsado}.`
          : Number(selected.total) > 0 ? 'Reembolso pendiente de confirmación.' : 'La venta no requiere reembolso.'}
        {selected.motivo_anulacion && ` Motivo: ${selected.motivo_anulacion}.`}</p>}
      <div className="d-flex flex-wrap gap-2">
        <button className="btn btn-primary" onClick={() => setShowNote(true)}>Ver nota</button>
        {isAdmin && selected.estado === 'CONFIRMADA' && <button className="btn btn-outline-danger" onClick={() => setAction('anular')}>Anular venta</button>}
        {isAdmin && selected.estado === 'ANULADA' && !selected.reembolsado_en && Number(selected.total) > 0 &&
          <button className="btn btn-outline-primary" onClick={() => setAction('reembolso')}>Registrar reembolso efectuado</button>}
      </div>
      {action && <form className="alert alert-warning mt-3" onSubmit={submit}>
        {action === 'anular' ? <label className="d-block">Motivo de anulación<textarea className="form-control" name="motivo" required maxLength={1000} /></label>
          : <><p>Confirma únicamente si ya devolviste {selected.moneda} {selected.total} al cliente.</p>
            <label>Método de reembolso<select name="metodo" className="form-select"><option value="EFECTIVO">Efectivo</option><option value="QR">QR</option></select></label></>}
        <div className="mt-2"><button className="btn btn-primary me-2" disabled={busy}>{action === 'anular' ? 'Confirmar anulación' : 'Confirmar reembolso efectuado'}</button>
          <button type="button" className="btn btn-outline-secondary" disabled={busy} onClick={() => setAction('')}>Cancelar</button></div>
      </form>}
      {showNote && <VentaNota sale={selected} onClose={() => setShowNote(false)} />}
    </section>}
  </>
}
