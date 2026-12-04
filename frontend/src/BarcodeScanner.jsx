import { useEffect, useRef, useState } from 'react'

export default function BarcodeScanner({ onRead, onClose, serial = false }) {
  const video = useRef(null)
  const manualCode = useRef(null)
  const receive = useRef(onRead)
  const seen = useRef(false)
  const [error, setError] = useState('')

  useEffect(() => { receive.current = onRead }, [onRead])

  useEffect(() => {
    let cancelled = false
    let stream
    let controls
    const stop = () => {
      controls?.stop()
      stream?.getTracks().forEach((track) => { if (track.readyState !== 'ended') track.stop() })
    }

    async function start() {
      try {
        const { BrowserMultiFormatReader } = await import('@zxing/browser')
        if (cancelled || seen.current) return
        if (!navigator.mediaDevices?.getUserMedia) throw new Error()
        stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false })
        if (cancelled || seen.current) {
          stop()
          return
        }
        const reader = new BrowserMultiFormatReader()
        controls = await reader.decodeFromStream(stream, video.current, (result, _error, readerControls) => {
          const code = result?.getText().trim()
          if (cancelled || seen.current || !code) return
          seen.current = true
          controls = readerControls
          stop()
          receive.current(code)
        })
        if (cancelled || seen.current) stop()
      } catch {
        stop()
        if (!cancelled && !seen.current) setError('La cámara no está disponible. Ingresa el código o usa un lector USB.')
      }
    }

    start()
    return () => {
      cancelled = true
      stop()
    }
  }, [])

  function manual() {
    const code = manualCode.current.value.trim()
    if (code && !seen.current) {
      seen.current = true
      receive.current(code)
    }
  }

  return (
    <section className="border rounded-4 bg-white p-3 mb-3" aria-label="Escáner de códigos">
      <div className="d-flex justify-content-between align-items-center mb-3">
        <h2 className="h5 mb-0">{serial ? 'Escanear número de serie' : 'Escanear código'}</h2>
        <button type="button" className="btn btn-sm btn-outline-secondary" onClick={onClose}>Cerrar escáner</button>
      </div>
      <video className="scanner-video" ref={video} playsInline muted aria-label="Vista previa de cámara" hidden={Boolean(error)} />
      {error && <p className="alert alert-warning mt-2" role="status">{error}</p>}
      <div className="mt-3">
        <label className="form-label" htmlFor="scanner-code">{serial ? 'Serie manual o lector USB' : 'Código manual o lector USB'}</label>
        <div className="input-group">
          <input className="form-control" id="scanner-code" ref={manualCode} maxLength={100} autoComplete="off"
            onKeyDown={(event) => { if (event.key === 'Enter') { event.preventDefault(); manual() } }} />
          <button type="button" className="btn btn-primary" onClick={manual}>Usar código</button>
        </div>
      </div>
    </section>
  )
}
