import { useEffect, useState } from 'react'
import { api, errorMessage } from './api'

const currency = new Intl.NumberFormat('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
const numbers = new Intl.NumberFormat('es-BO')
const timestamp = new Intl.DateTimeFormat('es-BO', { dateStyle: 'short', timeStyle: 'short', timeZone: 'America/La_Paz' })
export const bob = (value) => `BOB ${currency.format(value)}`
export const count = (value) => numbers.format(value)
export const percent = (value) => value == null ? 'No aplicable' : `${currency.format(value)} %`
export function dateTime(value) {
  const iso = String(value).replace(' ', 'T').replace(/([+-]\d\d)$/, '$1:00')
  return timestamp.format(new Date(/(?:Z|[+-]\d\d:\d\d)$/.test(iso) ? iso : iso + 'Z'))
}

export function useReporte(path, params) {
  const [state, setState] = useState({})
  const [attempt, setAttempt] = useState(0)
  useEffect(() => {
    const controller = new AbortController()
    api.get(path, { params, signal: controller.signal })
      .then(({ data }) => { if (!controller.signal.aborted) setState({ path, params, attempt, data }) })
      .catch((error) => { if (!controller.signal.aborted) setState({ path, params, attempt, error: errorMessage(error) }) })
    return () => controller.abort()
  }, [path, params, attempt])
  const current = state.path === path && state.params === params && state.attempt === attempt
  return { ...(current ? state : {}), retry: () => setAttempt((n) => n + 1) }
}

const periods = [
  ['hoy', 'Hoy'], ['ayer', 'Ayer'], ['semana', 'Esta semana'], ['mes', 'Este mes'],
  ['anterior', 'Mes anterior'], ['personalizado', 'Rango personalizado'],
]

export function FiltrosReporte({ initial, onApply, children }) {
  const [period, setPeriod] = useState(initial)
  return <form className="catalog-panel mb-3" onSubmit={(event) => {
    event.preventDefault()
    onApply(Object.fromEntries([...new FormData(event.currentTarget)].filter(([, value]) => value)))
  }}>
    <div className="row g-2 align-items-end">
      <Filtro name="periodo" label="Período" options={periods} value={period} onChange={(event) => setPeriod(event.target.value)} />
      {period === 'personalizado' && <>
        <Filtro name="desde" label="Desde" type="date" required />
        <Filtro name="hasta" label="Hasta" type="date" required />
      </>}
      {children}
      <div className="col-auto"><button className="btn btn-primary">Aplicar filtros</button></div>
    </div>
  </form>
}

export function Filtro({ name, label, options, ...props }) {
  return <label className="col-12 col-sm-6 col-xl-3 small">
    <span className="form-label d-block mb-1">{label}</span>
    {options
      ? <select className="form-select" name={name} {...props}>
          {options.map(([value, text]) => <option key={value} value={value}>{text}</option>)}
        </select>
      : <input className="form-control" name={name} maxLength={150} {...props} />}
  </label>
}

export function PeriodoVisible({ period }) {
  return <p className="text-body-secondary small">{period.desde} al {period.hasta} · America/La_Paz</p>
}

export function EstadoReporte({ state }) {
  if (state.error) return <div className="alert alert-danger" role="alert">
    <p>{state.error}</p><button className="btn btn-outline-danger btn-sm" onClick={state.retry}>Reintentar</button>
  </div>
  return <p role="status">Cargando datos…</p>
}

export function Indicadores({ data, fields }) {
  return <dl className="row g-2 mb-4">
    {fields.map(([key, label, format = count]) => <div className="col-6 col-md-4 col-xl-3" key={key}>
      <div className="bg-white border rounded-3 p-3 h-100">
        <dt className="small text-body-secondary">{label}</dt>
        <dd className="h5 mb-0 mt-1 text-break">{format(data[key])}</dd>
      </div>
    </div>)}
  </dl>
}

export function TablaReporte({ title, rows, fields, onPage }) {
  const items = rows.data ?? rows
  return <section className="catalog-panel mb-3">
    <h2 className="h6">{title}</h2>
    {items.length ? <div className="table-responsive">
      <table className="table table-sm align-middle mb-0" aria-label={title}>
        <thead><tr>{fields.map(([id, label]) => <th key={id} scope="col">{label}</th>)}</tr></thead>
        <tbody>{items.map((row, index) => <tr key={index}>
          {fields.map(([id, , format]) => <td key={id}>{format ? format(row[id], row) : (row[id] ?? '—')}</td>)}
        </tr>)}</tbody>
      </table>
    </div> : <p className="text-body-secondary mb-0">Sin resultados.</p>}
    {rows.last_page > 1 && <div className="d-flex flex-wrap align-items-center gap-2 mt-3" aria-label="Paginación">
      <button className="btn btn-sm btn-outline-secondary" disabled={rows.current_page <= 1} onClick={() => onPage(rows.current_page - 1)}>Anterior</button>
      <span>Página {rows.current_page} de {rows.last_page}</span>
      <button className="btn btn-sm btn-outline-secondary" disabled={rows.current_page >= rows.last_page} onClick={() => onPage(rows.current_page + 1)}>Siguiente</button>
    </div>}
  </section>
}
