import { useEffect, useState } from 'react'
import { api, errorMessage } from './api'

const fields = [
  ['nombre', 'Nombre comercial', 150], ['documento', 'NIT o documento', 60], ['contacto', 'Nombre de contacto', 120],
  ['telefono', 'Teléfono', 60], ['direccion', 'Dirección', 250], ['correo', 'Correo electrónico', 254],
]

export default function Suppliers() {
  const [items, setItems] = useState(null)
  const [editing, setEditing] = useState(null)
  const [remove, setRemove] = useState(null)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [revision, setRevision] = useState(0)

  useEffect(() => {
    const controller = new AbortController()
    api.get('/api/proveedores', { signal: controller.signal }).then(({ data }) => {
      if (!controller.signal.aborted) setItems(data.data)
    }).catch((failure) => { if (!controller.signal.aborted) setError(errorMessage(failure)) })
    return () => controller.abort()
  }, [revision])

  async function perform(work) {
    setError('')
    setBusy(true)
    try {
      await work()
      setEditing(null)
      setRemove(null)
      setRevision((value) => value + 1)
    } catch (failure) {
      setError(errorMessage(failure))
    } finally {
      setBusy(false)
    }
  }

  function save(event) {
    event.preventDefault()
    const data = Object.fromEntries(new FormData(event.currentTarget))
    data.activo = data.activo === 'on'
    perform(() => editing.id ? api.patch(`/api/proveedores/${editing.id}`, data) : api.post('/api/proveedores', data))
  }

  return <>
    <div className="d-flex justify-content-between flex-wrap gap-2 mb-4">
      <h1>Proveedores</h1><button className="btn btn-primary" disabled={busy || !!editing || !!remove} onClick={() => setEditing({})}>Nuevo proveedor</button>
    </div>
    {error && <p className="alert alert-danger" role="alert">{error}</p>}
    {!items && !error && <p role="status">Cargando proveedores…</p>}
    {editing && <form className="catalog-panel mb-3" onSubmit={save}>
      <h2 className="h5">{editing.id ? 'Editar proveedor' : 'Nuevo proveedor'}</h2>
      <fieldset className="row g-2" disabled={busy}>
        {fields.map(([name, label, limit]) => <label className="col-md-6" key={name}>{label}
          <input className="form-control" name={name} type={name === 'correo' ? 'email' : name === 'telefono' ? 'tel' : 'text'}
            maxLength={limit} defaultValue={editing[name] ?? ''} required={name === 'nombre'} />
        </label>)}
        <label className="col-12">Observaciones<textarea className="form-control" name="observaciones" maxLength={2000} defaultValue={editing.observaciones ?? ''} /></label>
        <label className="form-check ms-2"><input type="checkbox" className="form-check-input" name="activo" defaultChecked={editing.activo ?? true} /> Activo</label>
      </fieldset>
      <button className="btn btn-primary me-2 mt-2" disabled={busy}>Guardar proveedor</button>
      <button className="btn btn-outline-secondary mt-2" type="button" disabled={busy} onClick={() => setEditing(null)}>Cancelar</button>
    </form>}
    {remove && <section className="alert alert-warning">
      <p>¿Eliminar a {remove.nombre}?</p><button className="btn btn-danger me-2" disabled={busy} onClick={() => perform(() => api.delete(`/api/proveedores/${remove.id}`))}>Confirmar eliminación</button>
      <button className="btn btn-outline-secondary" disabled={busy} onClick={() => setRemove(null)}>Cancelar</button>
    </section>}
    {items && <div className="catalog-panel table-responsive">
      <table className="table align-middle"><thead><tr><th>Nombre</th><th>Documento</th><th>Contacto</th><th>Teléfono</th><th>Estado</th><th>Acciones</th></tr></thead>
        <tbody>{items.map((item) => <tr key={item.id}><td>{item.nombre}</td><td>{item.documento || '—'}</td><td>{item.contacto || '—'}</td><td>{item.telefono || '—'}</td>
          <td>{item.activo ? 'Activo' : 'Inactivo'}</td><td className="text-nowrap">
            <button className="btn btn-sm btn-outline-secondary me-2" disabled={busy || !!editing || !!remove} onClick={() => setEditing(item)}>Editar</button>
            <button className="btn btn-sm btn-outline-danger" disabled={busy || !!editing || !!remove} onClick={() => setRemove(item)}>Eliminar</button></td></tr>)}</tbody>
      </table>
      {!items.length && <p>No hay proveedores.</p>}
    </div>}
  </>
}
