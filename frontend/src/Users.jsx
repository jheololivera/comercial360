import { useEffect, useState } from 'react'
import { errorMessage, listUsers, saveUser } from './api'

const newUser = { name: '', email: '', role: 'VENDEDOR', active: true }

function UserForm({ selected, onCancel, onSave }) {
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const editing = Boolean(selected.id)

  async function submit(event) {
    event.preventDefault()
    const values = Object.fromEntries(new FormData(event.currentTarget))
    values.active = values.active === 'true'
    if (editing && !values.password) delete values.password
    setBusy(true)
    setError('')
    try {
      const user = await saveUser(selected.id, values)
      onSave(user, Boolean(values.password))
    } catch (failure) {
      setError(errorMessage(failure))
    } finally {
      setBusy(false)
    }
  }

  return (
    <section className="bg-white border rounded-4 p-4 mb-4" aria-labelledby="user-form-title">
      <h2 className="h5 mb-3" id="user-form-title">{editing ? 'Editar usuario' : 'Nuevo usuario'}</h2>
      <form onSubmit={submit}>
        <div className="row g-3">
          <label className="col-md-6">Nombre
            <input className="form-control" name="name" defaultValue={selected.name} maxLength={120} required />
          </label>
          <label className="col-md-6">Correo electrónico
            <input className="form-control" name="email" type="email" defaultValue={selected.email} maxLength={254} required />
          </label>
          <label className="col-md-6">Rol
            <select className="form-select" name="role" defaultValue={selected.role}>
              <option value="VENDEDOR">Vendedor</option>
              <option value="ADMINISTRADOR">Administrador</option>
            </select>
          </label>
          <label className="col-md-6">Estado
            <select className="form-select" name="active" defaultValue={String(selected.active)}>
              <option value="true">Activo</option>
              <option value="false">Inactivo</option>
            </select>
          </label>
          <label className="col-md-6">{editing ? 'Nueva contraseña (opcional)' : 'Contraseña'}
            <input className="form-control" name="password" type="password" autoComplete="new-password" minLength={12} maxLength={72} required={!editing} />
            <span className="form-text">Al menos 12 caracteres.</span>
          </label>
        </div>
        {error && <p className="alert alert-danger mt-3" role="alert">{error}</p>}
        <div className="d-flex gap-2 mt-3">
          <button className="btn btn-primary" disabled={busy}>{busy ? 'Guardando…' : 'Guardar usuario'}</button>
          <button className="btn btn-outline-secondary" type="button" onClick={onCancel} disabled={busy}>Cancelar</button>
        </div>
      </form>
    </section>
  )
}

export default function Users({ onAccountChange }) {
  const [selected, setSelected] = useState(null)
  const [page, setPage] = useState(1)
  const [revision, setRevision] = useState(0)
  const [result, setResult] = useState(null)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')

  useEffect(() => {
    const request = new AbortController()
    listUsers(page, request.signal).then(
      (data) => { if (!request.signal.aborted) setResult(data) },
      (failure) => { if (!request.signal.aborted) setError(errorMessage(failure)) },
    )
    return () => request.abort()
  }, [page, revision])

  function reload() {
    setError('')
    setResult(null)
    setRevision((previous) => previous + 1)
  }

  function saved(user, changedPassword) {
    setSelected(null)
    setNotice('Usuario guardado.')
    onAccountChange(user, changedPassword)
    reload()
  }

  function changePage(nextPage) {
    setResult(null)
    setError('')
    setPage(nextPage)
  }

  return (
    <>
      <div className="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <h1 className="mb-0">Usuarios</h1>
        <button className="btn btn-primary" disabled={Boolean(selected)} onClick={() => { setNotice(''); setSelected(newUser) }}>
          <i className="bi bi-person-plus me-2" aria-hidden="true" />Nuevo usuario
        </button>
      </div>
      {selected && <UserForm key={selected.id ?? 'new'} selected={selected} onCancel={() => setSelected(null)} onSave={saved} />}
      {notice && <p className="alert alert-success" role="status">{notice}</p>}
      {error && <div className="alert alert-danger" role="alert">{error} <button className="btn btn-sm btn-outline-danger" onClick={reload}>Reintentar</button></div>}
      {!result && !error && <p role="status">Cargando usuarios…</p>}
      {result && (
        <section className="bg-white border rounded-4 p-3" aria-label="Lista de usuarios">
          <div className="table-responsive">
            <table className="table table-hover align-middle mb-0">
              <thead><tr><th scope="col">Nombre</th><th scope="col">Correo</th><th scope="col">Rol</th><th scope="col">Estado</th><th scope="col">Acciones</th></tr></thead>
              <tbody>
                {result.data.map((user) => (
                  <tr key={user.id}>
                    <td>{user.name}</td><td>{user.email}</td>
                    <td>{user.role === 'ADMINISTRADOR' ? 'Administrador' : 'Vendedor'}</td>
                    <td><span className={user.active ? 'text-success' : 'text-secondary'}>{user.active ? 'Activo' : 'Inactivo'}</span></td>
                    <td><button className="btn btn-sm btn-outline-secondary" aria-label={`Editar a ${user.name}`} onClick={() => { setNotice(''); setSelected(user) }} disabled={Boolean(selected)}>Editar</button></td>
                  </tr>
                ))}
                {result.data.length === 0 && <tr><td colSpan={5}>Aún no hay usuarios.</td></tr>}
              </tbody>
            </table>
          </div>
          {result.meta.last_page > 1 && (
            <nav className="d-flex gap-2 align-items-center mt-3" aria-label="Páginas de usuarios">
              <button className="btn btn-outline-secondary btn-sm" disabled={page === 1} onClick={() => changePage(page - 1)}>Anterior</button>
              <span>Página {page} de {result.meta.last_page}</span>
              <button className="btn btn-outline-secondary btn-sm" disabled={page >= result.meta.last_page} onClick={() => changePage(page + 1)}>Siguiente</button>
            </nav>
          )}
        </section>
      )}
    </>
  )
}
