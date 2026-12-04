import { useState } from 'react'
import { api, errorMessage } from './api'
import { dateTime, EstadoReporte, Filtro, PeriodoVisible, TablaReporte, useReporte } from './ReportesUI'

const modules = ['acceso', 'usuarios', 'catalogo', 'compras', 'inventario', 'ventas', 'cobros', 'negocio']
const actions = [
  'LOGIN_EXITOSO', 'LOGIN_FALLIDO', 'USUARIO_CREADO', 'USUARIO_MODIFICADO', 'ROL_CAMBIADO',
  'USUARIO_ACTIVADO', 'USUARIO_DESACTIVADO', 'PRECIO_REGISTRADO', 'COSTO_REGISTRADO', 'COSTO_REVISADO',
  'COMPRA_CONFIRMADA', 'COMPRA_ANULADA', 'INVENTARIO_INICIAL', 'AJUSTE_ENTRADA', 'AJUSTE_SALIDA',
  'VENTA_CONFIRMADA', 'VENTA_ANULADA', 'REEMBOLSO_CONFIRMADO', 'CONFIGURACION_MODIFICADA', 'IMPORTACION_CONFIRMADA',
]

const humanize = (value) => value.toLowerCase().replaceAll('_', ' ')

const fields = [
  ['fecha', 'Fecha', dateTime],
  ['usuario', 'Usuario', (name, row) => row.usuario_id ? `${name} (#${row.usuario_id})` : 'Sin usuario autenticado'],
  ['modulo', 'Módulo'], ['accion', 'Acción', humanize],
  ['entidad', 'Entidad', (entity, row) => [entity, row.entidad_id].filter(Boolean).join(' · ')],
  ['solicitud_id', 'Detalle', (id, row) => <details>
    <summary>Ver cambio</summary>
    <p className="small text-break mb-1">Solicitud {id}</p>
    {row.motivo && <p className="small mb-1">{humanize(row.motivo)}</p>}
    {['antes', 'despues'].map((key) => row[key] && <div key={key}>
      <strong>{key === 'antes' ? 'Anterior' : 'Posterior'}</strong>
      <pre className="text-wrap text-break small mb-1">{JSON.stringify(row[key], null, 2)}</pre>
    </div>)}
  </details>],
]

export default function Auditoria() {
  const [filters, setFilters] = useState({})
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const state = useReporte('/api/auditoria', filters)
  const data = state.data

  async function exportar() {
    setBusy(true)
    setError('')
    try {
      const response = await api.get('/api/auditoria/exportacion', { params: filters, responseType: 'blob' })
      const url = URL.createObjectURL(response.data)
      const link = document.createElement('a')
      link.href = url
      link.download = 'auditoria.csv'
      link.click()
      setTimeout(() => URL.revokeObjectURL(url), 1000)
    } catch (failure) {
      setError(errorMessage(failure))
    } finally {
      setBusy(false)
    }
  }

  return <>
    <h1 className="mb-3">Auditoría</h1>
    <form className="catalog-panel mb-3" onSubmit={(event) => {
      event.preventDefault()
      setFilters(Object.fromEntries([...new FormData(event.currentTarget)].filter(([, value]) => value)))
      setError('')
    }}>
      <div className="row g-2 align-items-end">
        <Filtro name="desde" label="Desde" type="date" />
        <Filtro name="hasta" label="Hasta" type="date" />
        <Filtro name="usuario_id" label="ID de usuario" type="number" min="1" step="1" />
        <Filtro name="modulo" label="Módulo" options={[[ '', 'Todos' ], ...modules.map((item) => [item, item])]} />
        <Filtro name="accion" label="Acción" options={[[ '', 'Todas' ], ...actions.map((item) => [item, humanize(item)])]} />
        <div className="col-auto"><button className="btn btn-primary">Aplicar filtros</button></div>
      </div>
    </form>
    {error && <p role="alert" className="alert alert-danger">{error}</p>}
    {data ? <>
      <div className="d-flex justify-content-between flex-wrap gap-2 mb-3">
        <PeriodoVisible period={data.periodo} />
        <button className="btn btn-outline-primary" disabled={busy} onClick={exportar}>{busy ? 'Exportando…' : 'Exportar CSV'}</button>
      </div>
      <TablaReporte title="Eventos registrados" rows={data.filas} fields={fields} onPage={(page) => setFilters((old) => ({ ...old, page }))} />
    </> : <EstadoReporte state={state} />}
  </>
}
