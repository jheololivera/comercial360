import { useEffect, useState } from 'react'
import { api, errorMessage } from './api'

export function ClienteForm({ customer, onSaved, onCancel }) {
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')

  async function save(event) {
    event.preventDefault()
    const fields = Object.fromEntries(new FormData(event.currentTarget))
    setError('')
    setBusy(true)
    try {
      const response = customer.id ? await api.patch(`/api/clientes/${customer.id}`, fields) : await api.post('/api/clientes', fields)
      onSaved(response.data.data)
    } catch (failure) {
      setError(errorMessage(failure))
    } finally {
      setBusy(false)
    }
  }

  return <form className="catalog-panel mb-3" onSubmit={save}>
    <h2 className="h5">{customer.id ? 'Editar cliente' : 'Nuevo cliente'}</h2>
    <fieldset className="row g-2" disabled={busy}>
      <label className="col-md-6">Nombre o razón social<input className="form-control" name="nombre" defaultValue={customer.nombre} required maxLength={150} /></label>
      <label className="col-md-6">CI o NIT<input className="form-control" name="documento" defaultValue={customer.documento ?? ''} maxLength={60} /></label>
      <label className="col-md-6">Teléfono<input className="form-control" name="telefono" type="tel" defaultValue={customer.telefono ?? ''} maxLength={60} /></label>
      <label className="col-md-6">Correo<input className="form-control" name="correo" type="email" defaultValue={customer.correo ?? ''} maxLength={254} /></label>
      <label className="col-12">Dirección<input className="form-control" name="direccion" defaultValue={customer.direccion ?? ''} maxLength={250} /></label>
    </fieldset>
    {error && <p className="alert alert-danger mt-2" role="alert">{error}</p>}
    <button className="btn btn-primary mt-3 me-2" disabled={busy}>Guardar cliente</button>
    <button className="btn btn-outline-secondary mt-3" type="button" onClick={onCancel} disabled={busy}>Cancelar</button>
  </form>
}

export default function Clientes() {
  const [query, setQuery] = useState({ q: '', page: 1 })
  const [result, setResult] = useState(null)
  const [editing, setEditing] = useState(null)
  const [error, setError] = useState('')
  const [revision, setRevision] = useState(0)

  useEffect(() => {
    const request = new AbortController()
    api.get('/api/clientes', { params: query, signal: request.signal })
      .then(({ data }) => { if (!request.signal.aborted) setResult(data) })
      .catch((failure) => { if (!request.signal.aborted) setError(errorMessage(failure)) })
    return () => request.abort()
  }, [query, revision])

  return <>
    <div className="d-flex justify-content-between gap-2 flex-wrap mb-3"><h1>Clientes</h1>
      <button className="btn btn-primary" disabled={Boolean(editing)} onClick={() => setEditing({})}>Nuevo cliente</button></div>
    {editing && <ClienteForm customer={editing} onCancel={() => setEditing(null)}
      onSaved={() => { setEditing(null); setRevision((n) => n + 1) }} />}
    <form className="row g-2 align-items-end mb-3" onSubmit={(event) => {
      event.preventDefault(); setError(''); setResult(null); setQuery({ q: new FormData(event.currentTarget).get('q'), page: 1 })
    }}>
      <label className="col-md">Nombre, documento o teléfono<input className="form-control" name="q" maxLength={150} /></label>
      <div className="col-auto"><button className="btn btn-outline-primary">Buscar</button></div>
    </form>
    {error && <p className="alert alert-danger" role="alert">{error}</p>}
    {!result && !error && <p role="status">Cargando clientes…</p>}
    {result && <div className="catalog-panel table-responsive"><table className="table">
      <thead><tr><th>Nombre</th><th>Documento</th><th>Teléfono</th><th>Acciones</th></tr></thead>
      <tbody>{result.data.map((item) => <tr key={item.id}>
        <td>{item.nombre}</td><td>{item.documento || '—'}</td><td>{item.telefono || '—'}</td>
        <td><button className="btn btn-sm btn-outline-secondary" disabled={Boolean(editing)} onClick={() => setEditing(item)}>Editar</button></td>
      </tr>)}</tbody>
    </table>
    {!result.data.length && <p>No se encontraron clientes.</p>}
    {result.last_page > 1 && <div className="d-flex gap-2">
      <button className="btn btn-outline-secondary btn-sm" disabled={query.page === 1} onClick={() => setQuery({ ...query, page: query.page - 1 })}>Anterior</button>
      <span>Página {query.page} de {result.last_page}</span>
      <button className="btn btn-outline-secondary btn-sm" disabled={query.page >= result.last_page} onClick={() => setQuery({ ...query, page: query.page + 1 })}>Siguiente</button>
    </div>}
    </div>}
  </>
}
