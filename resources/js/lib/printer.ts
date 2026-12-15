/**
 * Pengiriman byte ESC/POS langsung dari browser ke printer termal lewat Web Serial atau WebUSB (Chrome/Edge, HTTPS atau localhost).
 * Izin perangkat diberikan pengguna sekali; sambungan berikutnya memakai perangkat yang sudah diizinkan.
 */
type Kind = 'serial' | 'usb';

const nav = navigator as any;
let serialPort: any = null;
let usbDevice: any = null;
let usbOut = 0;

export const printerSupport = { serial: 'serial' in navigator, usb: 'usb' in navigator };
export const savedKind = (): Kind | null => (localStorage.getItem('printer.kind') as Kind | null);
export const isConnected = () => !!serialPort || !!usbDevice;

export function fromBase64(b64: string): Uint8Array {
    const bin = atob(b64);
    return Uint8Array.from(bin, (c) => c.charCodeAt(0));
}

async function openSerial(port: any) {
    await port.open({ baudRate: Number(localStorage.getItem('printer.baud') ?? 9600) });
    serialPort = port;
}

async function openUsb(dev: any) {
    await dev.open();
    if (dev.configuration === null) await dev.selectConfiguration(1);
    for (const itf of dev.configuration.interfaces) {
        const alt = itf.alternates.find((a: any) => a.endpoints.some((e: any) => e.direction === 'out' && e.type === 'bulk'));
        if (alt) {
            await dev.claimInterface(itf.interfaceNumber);
            usbOut = alt.endpoints.find((e: any) => e.direction === 'out' && e.type === 'bulk').endpointNumber;
            usbDevice = dev;
            return;
        }
    }
    throw new Error('Printer USB tidak memiliki endpoint tulis.');
}

/** Pilih perangkat baru (harus dari klik pengguna). */
export async function connect(kind: Kind) {
    if (kind === 'serial') {
        if (!printerSupport.serial) throw new Error('Browser ini tidak mendukung Web Serial; gunakan Chrome atau Edge.');
        await openSerial(await nav.serial.requestPort());
    } else {
        if (!printerSupport.usb) throw new Error('Browser ini tidak mendukung WebUSB; gunakan Chrome atau Edge.');
        await openUsb(await nav.usb.requestDevice({ filters: [] }));
    }
    localStorage.setItem('printer.kind', kind);
}

/** Sambung ulang perangkat yang pernah diizinkan, tanpa dialog. */
export async function reconnect(): Promise<boolean> {
    if (isConnected()) return true;
    const kind = savedKind();
    try {
        if (kind === 'serial' && printerSupport.serial) {
            const ports = await nav.serial.getPorts();
            if (ports[0]) { await openSerial(ports[0]); return true; }
        }
        if (kind === 'usb' && printerSupport.usb) {
            const devs = await nav.usb.getDevices();
            if (devs[0]) { await openUsb(devs[0]); return true; }
        }
    } catch {
        /* biarkan pengguna menyambung manual */
    }
    return false;
}

export async function disconnect() {
    try { await serialPort?.close(); } catch { /* abaikan */ }
    try { await usbDevice?.close(); } catch { /* abaikan */ }
    serialPort = null;
    usbDevice = null;
}

export async function sendBytes(bytes: Uint8Array) {
    if (!(await reconnect())) throw new Error('Printer belum tersambung. Klik "Sambung printer".');
    if (serialPort) {
        const w = serialPort.writable.getWriter();
        try { await w.write(bytes); } finally { w.releaseLock(); }
    } else {
        for (let i = 0; i < bytes.length; i += 4096) await usbDevice.transferOut(usbOut, bytes.slice(i, i + 4096));
    }
}

export function downloadBytes(bytes: Uint8Array, name: string) {
    const url = URL.createObjectURL(new Blob([bytes as BlobPart], { type: 'application/octet-stream' }));
    const a = document.createElement('a');
    a.href = url;
    a.download = name;
    a.click();
    URL.revokeObjectURL(url);
}
