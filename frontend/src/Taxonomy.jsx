import { useEffect, useState } from 'react'
import { errorMessage } from './api'
import { listLabels, removeLabel, saveLabel } from './catalogApi'

export default function Taxonomy({ type }) {
  const category = type === 'categorias'
  const singular = category ? 'categoría' : 'marca'
  const [items, setItems] = useState(null)
  const [selected, setSelected] = useState(null)
  const [removing, setRemoving] = useState(null)
  const [notice, setNotice] = useState('')
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [revision, setRevision] = useState(0)

  useEffect(() => {
    const request = new AbortController()
    listLabels(type, request.signal).then(
      (data) => { if (!request.signal.aborted) setItems(data) },
      (failure) => { if (!request.signal.aborted) setError(errorMessage(failure)) },
    )
    return () => request.abort()
  }, [type, revision])

  function choose(item) {
    setSelected(item)
    setRemoving(null)
    setError('')
    setNotice('')
  }

  async function submit(event) {
    event.preventDefault()
    const fields = Object.fromEntries(new FormData(event.currentTarget))
    fields.activo = fields.activo === 'on'
    setBusy(true)
    setError('')
    try {
      await saveLabel(type, selected.id, fields)
      setSelected(null)
      setNotice('Cambios guardados.')
      setRevision((value) => value + 1)
    } catch (failure) {
      setError(errorMessage(failure))
    } finally {
      setBusy(false)
    }
  }

  async function remove() {
    setBusy(true)
    setError('')
    try {
      await removeLabel(type, removing.id)
      setRemoving(null)
      setNotice('Registro eliminado.')
      setRevision((value) => value + 1)
    } catch (failure) {
      setError(errorMessage(failure))
    } finally {
      setBusy(false)
    }
  }

  return (
    <>
      <div className="d-flex justify-content-between flex-wrap align-items-center gap-3 mb-4">
        <h1 className="mb-0">{category ? 'Categorías' : 'Marcas'}</h1>
        <button className="btn btn-primary" disabled={busy || Boolean(selected) || Boolean(removing)} onClick={() => choose({})}>Nueva {singular}</button>
      </div>
      {notice && <p className="alert alert-success" role="status">{notice}</p>}
      {error && <div className="alert alert-danger" role="alert">{error}
        {!items && <button className="btn btn-sm btn-outline-danger ms-2" onClick={() => { setError(''); setRevision((value) => value + 1) }}>Reintentar</button>}
      </div>}
      {selected && <section className="catalog-panel mb-4">
        <h2 className="h5">{selected.id ? `Editar ${singular}` : `Nueva ${singular}`}</h2>
        <form key={selected.id ?? 'new'} onSubmit={submit}>
          <fieldset disabled={busy}>
            <label className="form-label w-100">Nombre<input className="form-control" name="nombre" defaultValue={selected.nombre} maxLength={120} required /></label>
            {category && <label className="form-label w-100">Descripción<textarea className="form-control" name="descripcion" defaultValue={selected.descripcion ?? ''} maxLength={1000} rows={3} /></label>}
            <label className="form-check mt-2"><input type="checkbox" name="activo" className="form-check-input" defaultChecked={selected.activo ?? true} /> Activa</label>
          </fieldset>
          <button className="btn btn-primary mt-3 me-2" disabled={busy}>{busy ? 'Guardando…' : 'Guardar'}</button>
          <button className="btn btn-outline-secondary mt-3" type="button" disabled={busy} onClick={() => choose(null)}>Cancelar</button>
        </form>
      </section>}
      {removing && <section className="alert alert-warning">
        <p>¿Eliminar {singular} <strong>{removing.nombre}</strong>?</p>
        <button className="btn btn-danger me-2" disabled={busy} onClick={remove}>Confirmar eliminación</button>
        <button className="btn btn-outline-secondary" disabled={busy} onClick={() => choose(null)}>Cancelar</button>
      </section>}
      {!items && !error && <p role="status">Cargando registros…</p>}
      {items && <section className="catalog-panel">
        <div className="table-responsive">
          <table className="table align-middle mb-0">
            <thead><tr><th>Nombre</th>{category && <th>Descripción</th>}<th>Estado</th><th>Acciones</th></tr></thead>
            <tbody>{items.map((item) => <tr key={item.id}>
              <td>{item.nombre}</td>{category && <td>{item.descripcion || '—'}</td>}
              <td>{item.activo ? 'Activa' : 'Inactiva'}</td>
              <td><div className="d-flex gap-2">
                <button className="btn btn-outline-secondary btn-sm" disabled={busy || Boolean(selected) || Boolean(removing)} onClick={() => choose(item)} aria-label={`Editar ${item.nombre}`}>Editar</button>
                <button className="btn btn-outline-danger btn-sm" disabled={busy || Boolean(selected) || Boolean(removing)} onClick={() => { choose(null); setRemoving(item) }} aria-label={`Eliminar ${item.nombre}`}>Eliminar</button>
              </div></td>
            </tr>)}</tbody>
          </table>
        </div>
        {items.length === 0 && <p className="text-secondary mt-3 mb-0">Aún no hay registros.</p>}
      </section>}
    </>
  )
}
