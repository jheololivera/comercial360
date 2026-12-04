import { useEffect, useState } from 'react'
import { Link, NavLink, Navigate, Route, Routes } from 'react-router'
import { checkHealth, currentUser, errorMessage, signOut, watchSession } from './api'
import Login from './Login'
import Products from './Products'
import PuntoVenta from './PuntoVenta'
import Ventas from './Ventas'
import Clientes from './Clientes'
import Negocio from './Negocio'
import Inventory from './Inventory'
import StockPurchases from './StockPurchases'
import Suppliers from './Suppliers'
import Taxonomy from './Taxonomy'
import Users from './Users'

function Icon({ name }) {
  return <i className={`bi bi-${name}`} aria-hidden="true" />
}

function Home() {
  const [status, setStatus] = useState('loading')
  const [attempt, setAttempt] = useState(0)

  useEffect(() => {
    const request = new AbortController()
    checkHealth(request.signal).then(
      () => { if (!request.signal.aborted) setStatus('ready') },
      () => { if (!request.signal.aborted) setStatus('error') },
    )
    return () => request.abort()
  }, [attempt])

  function retry() {
    setStatus('loading')
    setAttempt((previous) => previous + 1)
  }

  return (
    <>
      <h1>Inicio</h1>
      <section className="service-card bg-white border rounded-4 shadow-sm p-4 mt-4" aria-labelledby="service-title">
        <div className="service-icon mb-3"><Icon name="activity" /></div>
        <h2 className="h5" id="service-title">Conexión con la API</h2>
        <p className="mb-0" role="status">
          {status === 'loading' && <><span className="spinner-border spinner-border-sm me-2" aria-hidden="true" />Comprobando conexión…</>}
          {status === 'ready' && <span className="text-success"><Icon name="check-circle" /> API disponible</span>}
          {status === 'error' && <span className="text-danger"><Icon name="exclamation-circle" /> No se pudo conectar. Comprueba que Laravel esté en ejecución.</span>}
        </p>
        {status === 'error' && <button className="btn btn-outline-primary mt-3" onClick={retry}>Reintentar</button>}
      </section>
    </>
  )
}

function Workspace({ user, onLogout, onAccountChange }) {
  const [compact, setCompact] = useState(false)
  const [mobileOpen, setMobileOpen] = useState(false)
  const [leaving, setLeaving] = useState(false)
  const [logoutError, setLogoutError] = useState('')
  const isAdmin = user.role === 'ADMINISTRADOR'

  async function logout() {
    setLeaving(true)
    setLogoutError('')
    try {
      await signOut()
      onLogout()
    } catch (error) {
      setLogoutError(errorMessage(error))
    } finally {
      setLeaving(false)
    }
  }

  return (
    <div className={`shell${compact ? ' shell-compact' : ''}`}>
      <aside id="sidebar" className={`sidebar${mobileOpen ? ' sidebar-open' : ''}`}>
        <Link className="brand" to="/" aria-label="Comercial360" onClick={() => setMobileOpen(false)}>
          <span className="brand-icon"><Icon name="shop" /></span>
          <span className="sidebar-label">Comercial360</span>
        </Link>
        <nav aria-label="Principal">
          <NavLink to="/" end className="sidebar-link" aria-label="Inicio" title="Inicio" onClick={() => setMobileOpen(false)}>
            <Icon name="house-door" /><span className="sidebar-label">Inicio</span>
          </NavLink>
          <NavLink to="/productos" className="sidebar-link" aria-label="Productos" title="Productos" onClick={() => setMobileOpen(false)}>
            <Icon name="box-seam" /><span className="sidebar-label">Productos</span>
          </NavLink>
          {isAdmin && [
            ['/categorias', 'Categorías', 'tags'],
            ['/marcas', 'Marcas', 'bookmark'],
            ['/proveedores', 'Proveedores', 'truck'],
            ['/clientes', 'Clientes', 'people'],
            ['/negocio', 'Negocio', 'gear'],
          ].map(([path, title, icon]) => (
            <NavLink key={path} to={path} className="sidebar-link" aria-label={title} title={title} onClick={() => setMobileOpen(false)}>
              <Icon name={icon} /><span className="sidebar-label">{title}</span>
            </NavLink>
          ))}
          {[
            ['/compras', isAdmin ? 'Compras' : 'Recepción', 'box-arrow-in-down'],
            ['/inventario', 'Inventario', 'boxes'],
            ['/punto-de-venta', 'Punto de venta', 'cart'],
            ['/ventas', 'Ventas', 'receipt'],
          ].map(([path, title, icon]) => (
            <NavLink key={path} to={path} className="sidebar-link" aria-label={title} title={title} onClick={() => setMobileOpen(false)}>
              <Icon name={icon} /><span className="sidebar-label">{title}</span>
            </NavLink>
          ))}
          {isAdmin && (
            <NavLink to="/usuarios" className="sidebar-link" aria-label="Usuarios" title="Usuarios" onClick={() => setMobileOpen(false)}>
              <Icon name="people" /><span className="sidebar-label">Usuarios</span>
            </NavLink>
          )}
        </nav>
      </aside>
      <div className="workspace">
        <header className="toolbar bg-white border-bottom">
          <button className="btn btn-light d-none d-md-inline-flex" aria-label={compact ? 'Expandir menú' : 'Plegar menú'} aria-expanded={!compact} aria-controls="sidebar" onClick={() => setCompact(!compact)}>
            <Icon name="layout-sidebar" />
          </button>
          <button className="btn btn-light d-md-none" aria-label={mobileOpen ? 'Cerrar menú' : 'Abrir menú'} aria-expanded={mobileOpen} aria-controls="sidebar" onClick={() => setMobileOpen(!mobileOpen)}>
            <Icon name={mobileOpen ? 'x-lg' : 'list'} />
          </button>
          <div className="ms-auto d-flex align-items-center gap-3">
            <span className="text-truncate d-none d-sm-inline">{user.name}</span>
            <button className="btn btn-outline-secondary text-nowrap" onClick={logout} disabled={leaving}>
              <Icon name="box-arrow-right" /> {leaving ? 'Saliendo…' : 'Cerrar sesión'}
            </button>
          </div>
        </header>
        <main className="content">
          {logoutError && <p className="alert alert-danger" role="alert">{logoutError}</p>}
          <Routes>
            <Route path="/" element={<Home />} />
            <Route path="/iniciar-sesion" element={<Navigate to="/" replace />} />
            <Route path="/usuarios" element={isAdmin ? <Users onAccountChange={onAccountChange} /> : <Navigate to="/" replace />} />
            <Route path="/productos" element={<Products isAdmin={isAdmin} />} />
            <Route path="/punto-de-venta" element={<PuntoVenta key={user.id} userId={user.id} />} />
            <Route path="/ventas" element={<Ventas isAdmin={isAdmin} />} />
            <Route path="/clientes" element={isAdmin ? <Clientes /> : <Navigate to="/" replace />} />
            <Route path="/negocio" element={isAdmin ? <Negocio /> : <Navigate to="/" replace />} />
            <Route path="/compras" element={<StockPurchases key={String(isAdmin)} isAdmin={isAdmin} />} />
            <Route path="/inventario" element={<Inventory isAdmin={isAdmin} />} />
            <Route path="/proveedores" element={isAdmin ? <Suppliers /> : <Navigate to="/" replace />} />
            <Route path="/categorias" element={isAdmin ? <Taxonomy key="categorias" type="categorias" /> : <Navigate to="/" replace />} />
            <Route path="/marcas" element={isAdmin ? <Taxonomy key="marcas" type="marcas" /> : <Navigate to="/" replace />} />
            <Route path="*" element={<><h1>Página no encontrada</h1><Link to="/">Volver a Inicio</Link></>} />
          </Routes>
        </main>
      </div>
    </div>
  )
}

export default function App() {
  const [user, setUser] = useState(undefined)
  const [error, setError] = useState('')
  const [attempt, setAttempt] = useState(0)

  useEffect(() => watchSession(() => setUser(null)), [])

  useEffect(() => {
    const request = new AbortController()
    currentUser(request.signal).then(
      (account) => { if (!request.signal.aborted) setUser(account) },
      (failure) => { if (!request.signal.aborted) setError(errorMessage(failure)) },
    )
    return () => request.abort()
  }, [attempt])

  if (user === undefined) {
    return (
      <main className="login-page">
        {error ? (
          <div className="login-card bg-white border rounded-4">
            <p role="alert">{error}</p>
            <button className="btn btn-primary" onClick={() => { setError(''); setAttempt(attempt + 1) }}>Reintentar</button>
          </div>
        ) : <p role="status">Comprobando sesión…</p>}
      </main>
    )
  }

  if (!user) {
    return (
      <Routes>
        <Route path="/iniciar-sesion" element={<Login onLogin={setUser} />} />
        <Route path="*" element={<Navigate to="/iniciar-sesion" replace />} />
      </Routes>
    )
  }

  function accountChanged(account, changedPassword) {
    if (account.id === user.id) setUser(account.active && !changedPassword ? account : null)
  }

  return <Workspace user={user} onLogout={() => setUser(null)} onAccountChange={accountChanged} />
}
