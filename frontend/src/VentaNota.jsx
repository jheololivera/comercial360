import { useEffect, useRef, useState } from 'react'
import { api, errorMessage } from './api'

export default function VentaNota({ sale, onClose }) {
  const [format, setFormat] = useState('a4')
  const [document, setDocument] = useState(null)
  const [error, setError] = useState('')
  const frame = useRef(null)
  const filename = `nota-${sale.numero}.pdf`

  useEffect(() => {
    const request = new AbortController()
    let url
    api.get(`/api/ventas/${sale.id}/nota`, { params: { formato: format }, responseType: 'blob', signal: request.signal }).then(({ data }) => {
      if (request.signal.aborted) return
      url = URL.createObjectURL(data)
      setDocument({ url, blob: data })
    }).catch((failure) => { if (!request.signal.aborted) setError(errorMessage(failure)) })
    return () => {
      request.abort()
      if (url) URL.revokeObjectURL(url)
    }
  }, [sale.id, format])

  const file = document ? new File([document.blob], filename, { type: 'application/pdf' }) : null
  const shareable = file && navigator.canShare?.({ files: [file] })

  async function share() {
    try {
      await navigator.share({ files: [file], title: `Nota ${sale.numero}` })
    } catch (failure) {
      if (failure.name !== 'AbortError') setError('No se pudo compartir el PDF. Descárgalo para enviarlo manualmente.')
    }
  }

  function print() {
    try {
      frame.current.contentWindow.print()
    } catch {
      window.open(document.url, '_blank', 'noopener')
    }
  }

  return <section className="catalog-panel mt-3" aria-label="Nota de venta">
    <div className="d-flex justify-content-between flex-wrap align-items-center gap-2">
      <h2 className="h5 mb-0">Nota {sale.numero}</h2>
      <button type="button" className="btn btn-sm btn-outline-secondary" onClick={onClose}>Cerrar nota</button>
    </div>
    <label className="form-label mt-3">Formato
      <select className="form-select" value={format} onChange={(event) => { setDocument(null); setError(''); setFormat(event.target.value) }}>
        <option value="a4">A4</option><option value="termico">Térmico {sale.ancho} mm</option>
      </select>
    </label>
    {error && <p className="alert alert-danger" role="alert">{error}</p>}
    {!document && !error && <p role="status">Generando nota…</p>}
    {document && <>
      <div className="d-flex flex-wrap gap-2 mb-2">
        <a className="btn btn-primary" href={document.url} download={filename}>Descargar PDF</a>
        <button type="button" className="btn btn-outline-secondary" onClick={print}>Imprimir</button>
        <a className="btn btn-outline-secondary" href={document.url} target="_blank" rel="noopener">Abrir PDF</a>
        {shareable && <button type="button" className="btn btn-outline-primary" onClick={share}>Compartir PDF</button>}
      </div>
      <iframe ref={frame} className="w-100 border rounded-3" style={{ minHeight: '55vh' }} src={document.url} title="Vista previa de nota de venta" />
    </>}
  </section>
}
