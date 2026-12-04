import { useState } from 'react'
import { errorMessage, signIn } from './api'

export default function Login({ onLogin }) {
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [showPassword, setShowPassword] = useState(false)

  async function submit(event) {
    event.preventDefault()
    const fields = new FormData(event.currentTarget)
    setBusy(true)
    setError('')
    try {
      onLogin(await signIn(Object.fromEntries(fields)))
    } catch (failure) {
      setError(errorMessage(failure))
    } finally {
      setBusy(false)
    }
  }

  return (
    <main className="login-page">
      <section className="login-card bg-white border shadow-sm rounded-4" aria-labelledby="login-title">
        <div className="service-icon mb-3"><i className="bi bi-shop" aria-hidden="true" /></div>
        <p className="fw-semibold mb-2">Comercial360</p>
        <h1 className="h3 fw-bold mb-4" id="login-title">Iniciar sesión</h1>
        <form onSubmit={submit}>
          <div className="mb-3">
            <label className="form-label" htmlFor="login-email">Correo electrónico</label>
            <input className="form-control" id="login-email" name="email" type="email" autoComplete="username" maxLength={254} required />
          </div>
          <div className="mb-3">
            <label className="form-label" htmlFor="login-password">Contraseña</label>
            <div className="input-group">
              <input className="form-control" id="login-password" name="password" type={showPassword ? 'text' : 'password'} autoComplete="current-password" maxLength={72} required />
              <button className="btn btn-outline-secondary" type="button" onClick={() => setShowPassword(!showPassword)}>
                {showPassword ? 'Ocultar' : 'Mostrar'}
              </button>
            </div>
          </div>
          {error && <p className="alert alert-danger" role="alert">{error}</p>}
          <button className="btn btn-primary w-100" disabled={busy}>{busy ? 'Ingresando…' : 'Ingresar'}</button>
        </form>
      </section>
    </main>
  )
}
