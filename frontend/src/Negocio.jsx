import { useEffect, useState } from 'react'
import { api, errorMessage } from './api'

const fields = [['nombre', 'Nombre comercial', 150], ['nit', 'NIT', 60], ['direccion', 'Dirección', 250], ['telefono', 'Teléfono', 60]]

export default function Negocio() {
  const [data, setData] = useState(null)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [busy, setBusy] = useState(false)
  const [revision, setRevision] = useState(0)

  useEffect(() => {
    const request = new AbortController()
    api.get('/api/negocio', { signal: request.signal })
      .then((response) => { if (!request.signal.aborted) setData(response.data) })
      .catch((failure) => { if (!request.signal.aborted) setError(errorMessage(failure)) })
    return () => request.abort()
  }, [])

  async function save(event) {
    event.preventDefault()
    const form = new FormData(event.currentTarget)
    if (!form.get('logo')?.size) form.delete('logo')
    setBusy(true); setError(''); setNotice('')
    try {
      const response = await api.post('/api/negocio', form)
      setData(response.data); setRevision((n) => n + 1)
      setNotice('Configuración guardada para las próximas ventas.')
    } catch (failure) {
      setError(errorMessage(failure))
    } finally {
      setBusy(false)
    }
  }

  return <>
    <h1 className="mb-3">Configuración del negocio</h1>
    {notice && <p className="alert alert-success" role="status">{notice}</p>}
    {error && <p className="alert alert-danger" role="alert">{error}</p>}
    {!data && !error && <p role="status">Cargando configuración…</p>}
    {data && <form className="catalog-panel" key={revision} onSubmit={save}>
      <fieldset className="row g-3" disabled={busy}>
        {fields.map(([name, label, limit]) => <label key={name} className="col-md-6">{label}
          <input className="form-control" name={name} defaultValue={data[name] ?? ''} maxLength={limit} required={name === 'nombre'} /></label>)}
        <label className="col-md-6">Moneda<select className="form-select" name="moneda" defaultValue={data.moneda}>
          {['BOB', 'USD', 'EUR', 'PEN', 'BRL', 'ARS'].map((currency) => <option key={currency}>{currency}</option>)}</select></label>
        <label className="col-md-6">Ancho térmico<select className="form-select" name="ancho" defaultValue={data.ancho}><option value="80">80 mm</option><option value="58">58 mm</option></select></label>
        <label className="col-md-6">Logo PNG o JPEG<input className="form-control" name="logo" type="file" accept="image/png,image/jpeg" /></label>
        {data.tiene_logo && <label className="col-md-6"><input type="checkbox" name="quitar_logo" value="1" /> Retirar logo actual</label>}
        <label className="col-12">Pie de nota<textarea className="form-control" name="pie" maxLength={500} defaultValue={data.pie ?? ''} /></label>
        <label className="col-12">Condiciones comerciales<textarea className="form-control" name="condiciones" maxLength={1200} defaultValue={data.condiciones ?? ''} /></label>
      </fieldset>
      <button className="btn btn-primary mt-3" disabled={busy}>Guardar configuración</button>
    </form>}
  </>
}
