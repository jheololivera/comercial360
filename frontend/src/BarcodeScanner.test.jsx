import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { afterEach, expect, test, vi } from 'vitest'
import BarcodeScanner from './BarcodeScanner'

const decode = vi.hoisted(() => vi.fn())
vi.mock('@zxing/browser', () => ({
  BrowserMultiFormatReader: class {
    decodeFromStream(...args) { return decode(...args) }
  },
}))

afterEach(() => {
  cleanup()
  vi.unstubAllGlobals()
  decode.mockReset()
})

function setup() {
  const track = { readyState: 'live', stop: vi.fn(() => { track.readyState = 'ended' }) }
  const controls = { stop: vi.fn() }
  const stream = { getTracks: () => [track] }
  vi.stubGlobal('navigator', { mediaDevices: { getUserMedia: vi.fn().mockResolvedValue(stream) } })
  decode.mockResolvedValue(controls)
  return { track, controls }
}

test('la primera lectura se utiliza una sola vez y detiene la cámara', async () => {
  const { track, controls } = setup()
  const read = vi.fn()
  render(<BarcodeScanner onRead={read} onClose={() => {}} />)
  await waitFor(() => expect(decode).toHaveBeenCalledOnce())
  const callback = decode.mock.lastCall[2]
  act(() => {
    callback({ getText: () => '000777' }, undefined, controls)
    callback({ getText: () => '000777' }, undefined, controls)
  })
  expect(read).toHaveBeenCalledExactlyOnceWith('000777')
  expect(track.stop).toHaveBeenCalledOnce()
})

test('libera la cámara al cerrar el escáner', async () => {
  const { track, controls } = setup()
  const view = render(<BarcodeScanner onRead={() => {}} onClose={() => view.unmount()} />)
  await waitFor(() => expect(decode).toHaveBeenCalledOnce())
  fireEvent.click(screen.getByRole('button', { name: 'Cerrar escáner' }))
  expect(track.stop).toHaveBeenCalledOnce()
  expect(controls.stop).toHaveBeenCalled()
})
