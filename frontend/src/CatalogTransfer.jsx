import { useState } from 'react'
import { errorMessage } from './api'
import { catalogUpload, downloadCatalog } from './catalogApi'

export default function CatalogTransfer({ onImported, onClose }) {
  const [file, setFile] = useState(null)
  const [preview, setPreview] = useState(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')

  async function upload(confirm) {
    if (!file || busy) return
    setBusy(true)
    setError('')
    try {
      const result = await catalogUpload(file, confirm ? preview.digest : undefined)
      if (confirm) onImported(result.importados)
      else setPreview(result)
    } catch (failure) {
      setPreview(null)
      setError(errorMessage(failure))
    } finally {
      setBusy(false)
    }
  }

  async function download(action, format) {
    setError('')
    try {
      await downloadCatalog(action, format)
    } catch (failure) {
      setError(errorMessage(failure))
    }
  }

  return (
    <section className="catalog-panel mb-4" aria-labelledby="catalog-transfer-title">
      <div className="d-flex justify-content-between align-items-center gap-2 mb-3">
        <h2 className="h5 mb-0" id="catalog-transfer-title">Importar y exportar catálogo</h2>
        <button className="btn btn-outline-secondary btn-sm" onClick={onClose} disabled={busy}>Cerrar</button>
      </div>
      <div className="d-flex flex-wrap gap-2 mb-3">
        <button className="btn btn-outline-primary btn-sm" onClick={() => download('plantilla', 'xlsx')}>Plantilla XLSX</button>
        <button className="btn btn-outline-primary btn-sm" onClick={() => download('plantilla', 'csv')}>Plantilla CSV</button>
        <button className="btn btn-outline-secondary btn-sm" onClick={() => download('exportacion', 'xlsx')}>Exportar XLSX</button>
        <button className="btn btn-outline-secondary btn-sm" onClick={() => download('exportacion', 'csv')}>Exportar CSV</button>
      </div>
      <label className="form-label" htmlFor="catalog-file">Archivo XLSX o CSV</label>
      <input className="form-control" id="catalog-file" type="file" accept=".xlsx,.csv" disabled={busy}
        onChange={(event) => { setFile(event.target.files[0] ?? null); setPreview(null); setError('') }} />
      <p className="form-text">Hasta 500 productos. Crea primero las categorías y marcas que usarás en el archivo.</p>
      <button className="btn btn-primary" onClick={() => upload(false)} disabled={!file || busy}>Ver vista previa</button>
      {busy && <p className="mt-3" role="status">Procesando archivo…</p>}
      {error && <p className="alert alert-danger mt-3" role="alert">{error}</p>}
      {preview && (
        <div className="mt-3">
          <div className="table-responsive">
            <table className="table align-middle">
              <thead><tr><th>Fila</th><th>SKU</th><th>Producto</th><th>Categoría</th><th>Marca</th><th>Precio</th><th>Validación</th></tr></thead>
              <tbody>{preview.filas.map((row) => (
                <tr key={row.fila}>
                  <td>{row.fila}</td><td>{row.sku}</td><td>{row.nombre}</td><td>{row.categoria}</td><td>{row.marca}</td>
                  <td>{row.precio_venta}</td><td className={row.errores.length ? 'text-danger' : 'text-success'}>{row.errores.join(' ') || 'Válida'}</td>
                </tr>
              ))}</tbody>
            </table>
          </div>
          {preview.digest
            ? <button className="btn btn-primary" disabled={busy} onClick={() => upload(true)}>Confirmar importación de {preview.filas.length} productos</button>
            : <p className="text-danger mb-0">Corrige las filas indicadas para poder importar.</p>}
        </div>
      )}
    </section>
  )
}
