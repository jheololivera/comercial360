import { useState } from 'react'
import { errorMessage } from './api'
import { saveProduct } from './catalogApi'

export default function ProductEditor({ product, categories, brands, onSave, onClose }) {
  const [features, setFeatures] = useState(() => Object.entries(product.caracteristicas ?? {}).map(([name, value], index) => ({ id: index, name, value })))
  const [nextId, setNextId] = useState(features.length)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')

  function updateFeature(id, field, value) {
    setFeatures((rows) => rows.map((row) => row.id === id ? { ...row, [field]: value } : row))
  }

  async function submit(event) {
    event.preventDefault()
    const values = Object.fromEntries(new FormData(event.currentTarget))
    const keys = features.map((row) => row.name.trim())
    if (keys.includes('') || new Set(keys).size !== keys.length || features.some((row) => !row.value.trim())) {
      setError('Completa las características y usa un nombre diferente para cada una.')
      return
    }
    setBusy(true)
    setError('')
    try {
      const saved = await saveProduct(product.id, {
        ...values, activo: values.activo === 'on', requiere_serie: values.requiere_serie === 'on',
        caracteristicas: Object.fromEntries(features.map(({ name, value }) => [name.trim(), value.trim()])),
      })
      onSave(saved)
    } catch (failure) {
      setError(errorMessage(failure))
    } finally {
      setBusy(false)
    }
  }

  return (
    <section className="catalog-panel" aria-labelledby="product-form-title">
      <h1 className="h4 mb-4" id="product-form-title">{product.id ? 'Editar producto' : 'Nuevo producto'}</h1>
      <form onSubmit={submit}>
        {!categories.length || !brands.length ? <p className="alert alert-warning">Crea una categoría y una marca para guardar productos.</p> : null}
        <fieldset disabled={busy} className="row g-3">
          <label className="col-md-4">SKU<input className="form-control" name="sku" defaultValue={product.sku} maxLength={80} required /></label>
          <label className="col-md-8">Nombre comercial<input className="form-control" name="nombre" defaultValue={product.nombre} maxLength={150} required /></label>
          <label className="col-md-4">Modelo<input className="form-control" name="modelo" defaultValue={product.modelo ?? ''} maxLength={120} /></label>
          <label className="col-md-4">Categoría<select className="form-select" name="categoria_id" defaultValue={product.categoria?.id ?? ''} required>
            <option value="" disabled>Selecciona una categoría</option>
            {categories.map((item) => <option key={item.id} value={item.id}>{item.nombre}</option>)}
          </select></label>
          <label className="col-md-4">Marca<select className="form-select" name="marca_id" defaultValue={product.marca?.id ?? ''} required>
            <option value="" disabled>Selecciona una marca</option>
            {brands.map((item) => <option key={item.id} value={item.id}>{item.nombre}</option>)}
          </select></label>
          <label className="col-md-4">Precio de venta (BOB)<input className="form-control" name="precio_venta" type="number" min="0" max="999999999999.99" step="0.01" defaultValue={product.precio_venta} required /></label>
          <label className="col-md-4">Precio mínimo (BOB)<input className="form-control" name="precio_minimo" type="number" min="0" max="999999999999.99" step="0.01" defaultValue={product.precio_minimo} required /></label>
          <label className="col-md-4">Stock mínimo<input className="form-control" name="stock_minimo" type="number" min="0" max="2147483647" step="1" defaultValue={product.stock_minimo ?? 0} required /></label>
          <label className="col-12">Descripción<textarea className="form-control" name="descripcion" defaultValue={product.descripcion ?? ''} maxLength={4000} rows={3} /></label>
          <div className="col-12 d-flex flex-wrap gap-3">
            <label className="form-check"><input className="form-check-input" name="activo" type="checkbox" defaultChecked={product.activo ?? true} /> Activo</label>
            <label className="form-check"><input className="form-check-input" name="requiere_serie" type="checkbox" defaultChecked={product.requiere_serie ?? false} /> Requiere número de serie</label>
          </div>
          <div className="col-12">
            <h2 className="h6">Características</h2>
            {features.map((feature, index) => (
              <div className="row g-2 align-items-end mb-2" key={feature.id}>
                <label className="col-sm">Nombre<input className="form-control" aria-label={`Nombre de característica ${index + 1}`} value={feature.name} maxLength={80} required onChange={(event) => updateFeature(feature.id, 'name', event.target.value)} /></label>
                <label className="col-sm">Valor<input className="form-control" aria-label={`Valor de característica ${index + 1}`} value={feature.value} maxLength={250} required onChange={(event) => updateFeature(feature.id, 'value', event.target.value)} /></label>
                <div className="col-auto"><button type="button" className="btn btn-outline-secondary" onClick={() => setFeatures((rows) => rows.filter((row) => row.id !== feature.id))}>Quitar</button></div>
              </div>
            ))}
            <button className="btn btn-outline-primary btn-sm" type="button" disabled={features.length >= 30} onClick={() => {
              setFeatures([...features, { id: nextId, name: '', value: '' }])
              setNextId(nextId + 1)
            }}>Agregar característica</button>
          </div>
        </fieldset>
        {error && <p className="alert alert-danger mt-3" role="alert">{error}</p>}
        <div className="d-flex gap-2 mt-4">
          <button className="btn btn-primary" disabled={busy || !categories.length || !brands.length}>{busy ? 'Guardando…' : 'Guardar producto'}</button>
          <button className="btn btn-outline-secondary" type="button" onClick={onClose} disabled={busy}>Cancelar</button>
        </div>
      </form>
    </section>
  )
}
