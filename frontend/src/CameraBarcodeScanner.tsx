import { useEffect, useRef, useState } from 'react';

export default function CameraBarcodeScanner({ onScan, disabled = false }: { onScan: (value: string) => void; disabled?: boolean }) {
  const video = useRef<HTMLVideoElement>(null);
  const controls = useRef<{ stop: () => void } | null>(null);
  const generation = useRef(0);
  const [active, setActive] = useState(false);
  const [error, setError] = useState('');
  function stop() {
    generation.current++;
    controls.current?.stop(); controls.current = null;
    const stream = video.current?.srcObject;
    if (typeof MediaStream !== 'undefined' && stream instanceof MediaStream) stream.getTracks().forEach(track => track.stop());
    if (video.current) video.current.srcObject = null;
    setActive(false);
  }
  useEffect(() => {
    const visibility = () => { if (document.hidden) stop(); };
    document.addEventListener('visibilitychange', visibility);
    return () => { document.removeEventListener('visibilitychange', visibility); generation.current++; controls.current?.stop(); };
  }, []);
  useEffect(() => { if (disabled) stop(); }, [disabled]);
  async function start() {
    setError('');
    if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
      setError('Open the ERP using its HTTPS website address to scan with your phone camera. You can still type a barcode or use a keyboard scanner.'); return;
    }
    const session = ++generation.current;
    setActive(true);
    try {
      const { BrowserMultiFormatReader } = await import('@zxing/browser');
      if (session !== generation.current || !video.current) return;
      const reader = new BrowserMultiFormatReader();
      const handle = await reader.decodeFromConstraints({ audio: false, video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } } }, video.current, (result, _error, handle) => {
        if (result && session === generation.current) { handle.stop(); stop(); onScan(result.getText()); }
      });
      if (session !== generation.current) handle.stop(); else controls.current = handle;
    } catch (e) {
      if (session !== generation.current) return;
      stop();
      const name = (e as Error).name;
      setError(name === 'NotAllowedError' ? 'Camera permission was denied. Allow camera access in your browser settings, then try again.' : name === 'NotFoundError' ? 'No camera was found. Connect a camera or enter the barcode.' : 'Could not start the camera. Close other apps using it and try again.');
    }
  }
  return <div className="camera-scanner">
    <button type="button" disabled={disabled} onClick={active ? stop : start}>{active ? 'Stop camera' : 'Scan with phone camera'}</button>
    <div hidden={!active} className="camera-scanner-preview"><video ref={video} muted playsInline aria-label="Barcode camera preview" /><p role="status">Hold the whole barcode inside the camera view. Keep the phone steady.</p></div>
    {error && <p role="alert" className="camera-scanner-error">{error}</p>}
  </div>;
}
