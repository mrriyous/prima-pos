import {
    isPrinterPaired,
    loadPrinterPreferences,
    savePrinterPreferences,
} from "@/lib/printer/preferences";
import type { PrinterConnectionState, PrinterTransport } from "@/lib/printer/types";
import type {
    BluetoothDevice,
    BluetoothRemoteGATTCharacteristic,
    BluetoothRemoteGATTService,
    SerialPort,
} from "@/types/web-bluetooth";

const BLE_CHUNK_SIZE = 100;
const BLE_CHUNK_DELAY_MS = 30;
const BLE_ADVERTISEMENT_TIMEOUT_MS = 12_000;

const PRINTER_SERVICES = [
    "000018f0-0000-1000-8000-00805f9b34fb",
    "e7810a71-73ae-499d-8c15-faa9aef0c3f2",
    "49535343-fe7d-4ae5-8fa9-9fafd205e455",
    "6e400001-b5a3-f393-e0a9-e50e24dcca9e",
    "0000ff00-0000-1000-8000-00805f9b34fb",
    "0000ffe0-0000-1000-8000-00805f9b34fb",
    "0000ae30-0000-1000-8000-00805f9b34fb",
    "0000ff12-0000-1000-8000-00805f9b34fb",
    "0000fff0-0000-1000-8000-00805f9b34fb",
];

type Listener = (state: PrinterConnectionState) => void;

function emptyState(): PrinterConnectionState {
    const prefs = loadPrinterPreferences();

    return {
        connected: false,
        connecting: false,
        printing: false,
        deviceName: prefs.lastDeviceName,
        transport: prefs.transport,
        error: null,
    };
}

class ReceiptPrinterClient {
    private bluetoothDevice: BluetoothDevice | null = null;
    private characteristic: BluetoothRemoteGATTCharacteristic | null = null;
    private serialPort: SerialPort | null = null;
    private serialWriter: WritableStreamDefaultWriter<Uint8Array> | null = null;
    private disconnectHandler: (() => void) | null = null;
    private state: PrinterConnectionState = emptyState();
    private readonly listeners = new Set<Listener>();
    private reconnectPromise: Promise<void> | null = null;

    getState(): PrinterConnectionState {
        return { ...this.state };
    }

    subscribe(listener: Listener): () => void {
        this.listeners.add(listener);
        listener(this.getState());

        return () => {
            this.listeners.delete(listener);
        };
    }

    browserSupport(): { bluetooth: boolean; serial: boolean } {
        return {
            bluetooth: Boolean(navigator.bluetooth),
            serial: Boolean(navigator.serial),
        };
    }

    async pairBluetooth(): Promise<void> {
        if (!navigator.bluetooth) {
            throw new Error(
                "Browser ini tidak mendukung Bluetooth. Gunakan Chrome atau Edge di komputer kasir.",
            );
        }

        this.setState({ connecting: true, error: null });
        try {
            const device = await navigator.bluetooth.requestDevice({
                acceptAllDevices: true,
                optionalServices: PRINTER_SERVICES,
            });
            await this.connectBluetoothDevice(device);
            this.remember("bluetooth", device.name ?? "Printer Bluetooth", device.id);
        } catch (error) {
            this.setState({
                connecting: false,
                error: printerErrorMessage(error),
            });
            throw error instanceof Error ? error : new Error(printerErrorMessage(error));
        }
    }

    async pairSerial(): Promise<void> {
        if (!navigator.serial) {
            throw new Error(
                "Browser ini tidak mendukung port COM/USB. Gunakan Chrome atau Edge di komputer kasir.",
            );
        }

        this.setState({ connecting: true, error: null });
        try {
            const port = await navigator.serial.requestPort();
            await this.connectSerialPort(port);
            this.remember("serial", "Printer COM/USB");
        } catch (error) {
            this.setState({
                connecting: false,
                error: printerErrorMessage(error),
            });
            throw error instanceof Error ? error : new Error(printerErrorMessage(error));
        }
    }

    async ensureConnected(): Promise<void> {
        if (this.isReady()) return;
        if (this.reconnectPromise) {
            await this.reconnectPromise;
            if (this.isReady()) return;
        }

        const prefs = loadPrinterPreferences();
        if (!prefs.transport) {
            throw new Error("Printer belum dihubungkan.");
        }

        this.reconnectPromise = this.reconnect(prefs)
            .catch((error) => {
                this.setState({
                    connecting: false,
                    error: printerErrorMessage(error),
                });
                throw error instanceof Error ? error : new Error(printerErrorMessage(error));
            })
            .finally(() => {
                this.reconnectPromise = null;
            });

        await this.reconnectPromise;
    }

    async restoreIfPaired(): Promise<boolean> {
        if (this.isReady()) return true;
        if (!isPrinterPaired()) return false;

        try {
            await this.ensureConnected();
            return this.isReady();
        } catch {
            return false;
        }
    }

    async print(data: Uint8Array): Promise<void> {
        await this.ensureConnected();
        this.setState({ printing: true, error: null });
        try {
            await this.writeBytes(data);
            this.setState({ printing: false });
        } catch {
            this.characteristic = null;
            this.setState({ connected: false });
            try {
                await this.ensureConnected();
                await this.writeBytes(data);
                this.setState({ printing: false, error: null });
            } catch (retryError) {
                this.setState({
                    printing: false,
                    error: printerErrorMessage(retryError),
                });
                throw retryError instanceof Error
                    ? retryError
                    : new Error(printerErrorMessage(retryError));
            }
        }
    }

    async disconnect(): Promise<void> {
        this.detachBluetoothDisconnectHandler();
        this.bluetoothDevice?.gatt?.disconnect();
        this.bluetoothDevice = null;
        this.characteristic = null;
        await this.releaseSerial();
        this.setState({
            connected: false,
            connecting: false,
            printing: false,
            error: null,
        });
    }

    async forget(): Promise<void> {
        await this.disconnect();
        const prefs = loadPrinterPreferences();
        savePrinterPreferences({
            ...prefs,
            lastDeviceName: null,
            bluetoothDeviceId: null,
            transport: null,
        });
        this.setState({ deviceName: null, transport: null, error: null });
    }

    private async reconnect(prefs: ReturnType<typeof loadPrinterPreferences>): Promise<void> {
        this.setState({ connecting: true, error: null });
        if (prefs.transport === "bluetooth") {
            await this.reconnectBluetooth(prefs.bluetoothDeviceId, prefs.lastDeviceName);
            return;
        }
        if (prefs.transport === "serial") {
            await this.reconnectSerial();
            return;
        }
        throw new Error("Printer belum dihubungkan.");
    }

    private isReady(): boolean {
        if (this.characteristic && this.bluetoothDevice?.gatt?.connected) {
            return true;
        }

        return this.serialWriter !== null && this.serialPort !== null;
    }

    private async reconnectBluetooth(
        deviceId: string | null,
        deviceName: string | null,
    ): Promise<void> {
        if (!navigator.bluetooth?.getDevices) {
            throw new Error(
                "Hubungkan ulang printer dari halaman Printer struk. Browser tidak menyimpan perangkat Bluetooth.",
            );
        }

        const devices = await navigator.bluetooth.getDevices();
        const match =
            devices.find((device) => deviceId && device.id === deviceId) ??
            devices.find((device) => deviceName && device.name === deviceName) ??
            devices[0];
        if (!match) {
            throw new Error(
                "Printer Bluetooth belum diizinkan di browser ini. Hubungkan lagi dari Printer struk.",
            );
        }

        await this.connectBluetoothDevice(match);
        this.remember("bluetooth", match.name ?? deviceName ?? "Printer Bluetooth", match.id);
    }

    private async reconnectSerial(): Promise<void> {
        if (!navigator.serial?.getPorts) {
            throw new Error("Hubungkan ulang printer dari halaman Printer struk.");
        }

        const ports = await navigator.serial.getPorts();
        const port = ports[0];
        if (!port) {
            throw new Error("Port printer belum diizinkan. Hubungkan lagi dari Printer struk.");
        }

        await this.connectSerialPort(port);
        this.remember("serial", "Printer COM/USB");
    }

    private async connectBluetoothDevice(device: BluetoothDevice): Promise<void> {
        if (!device.gatt) {
            throw new Error("Printer Bluetooth tidak menyediakan koneksi GATT.");
        }

        this.detachBluetoothDisconnectHandler();
        this.bluetoothDevice = device;
        this.disconnectHandler = () => {
            if (this.bluetoothDevice === device) {
                this.characteristic = null;
                this.setState({ connected: false });
            }
        };
        device.addEventListener("gattserverdisconnected", this.disconnectHandler);

        await this.openBluetoothGatt(device);
        const characteristic = await findWritableCharacteristic(device.gatt);
        if (!characteristic) {
            throw new Error(
                "Printer terhubung, tetapi tidak menerima perintah cetak. Coba port COM/USB jika ini printer Classic Bluetooth.",
            );
        }

        this.characteristic = characteristic;
        const name = device.name ?? "Printer Bluetooth";
        this.setState({
            connected: true,
            connecting: false,
            deviceName: name,
            transport: "bluetooth",
            error: null,
        });
    }

    private async openBluetoothGatt(device: BluetoothDevice): Promise<void> {
        if (!device.gatt) {
            throw new Error("Printer Bluetooth tidak menyediakan koneksi GATT.");
        }
        if (device.gatt.connected) return;

        try {
            await device.gatt.connect();
            return;
        } catch (directError) {
            if (!device.watchAdvertisements) {
                throw directError;
            }
        }

        await new Promise<void>((resolve, reject) => {
            const controller = new AbortController();
            const timeout = window.setTimeout(() => {
                controller.abort();
                reject(
                    new Error(
                        "Printer tidak ditemukan di dekat mesin. Nyalakan printer lalu coba lagi.",
                    ),
                );
            }, BLE_ADVERTISEMENT_TIMEOUT_MS);

            const onAdvertisement = (): void => {
                window.clearTimeout(timeout);
                device
                    .gatt!.connect()
                    .then(() => resolve())
                    .catch(reject);
            };

            device.addEventListener("advertisementreceived", onAdvertisement, {
                once: true,
                signal: controller.signal,
            });
            device.watchAdvertisements!({ signal: controller.signal }).catch((error) => {
                window.clearTimeout(timeout);
                reject(error);
            });
        });
    }

    private async connectSerialPort(port: SerialPort): Promise<void> {
        await this.releaseSerial();
        try {
            await port.open({ baudRate: 9600 });
        } catch (error) {
            const message = error instanceof DOMException ? error.message : String(error);
            if (!/already open/i.test(message)) {
                throw error;
            }
        }

        if (!port.writable) {
            throw new Error("Port printer tidak dapat ditulis.");
        }

        this.serialPort = port;
        this.serialWriter = port.writable.getWriter();
        this.setState({
            connected: true,
            connecting: false,
            deviceName: "Printer COM/USB",
            transport: "serial",
            error: null,
        });
    }

    private async writeBytes(data: Uint8Array): Promise<void> {
        if (this.characteristic) {
            await this.writeBluetooth(data);
            return;
        }
        if (this.serialWriter) {
            await this.serialWriter.write(data);
            return;
        }
        throw new Error("Printer tidak siap menerima data.");
    }

    private async writeBluetooth(data: Uint8Array): Promise<void> {
        const characteristic = this.characteristic;
        if (!characteristic) {
            throw new Error("Karakteristik printer Bluetooth hilang.");
        }

        for (let offset = 0; offset < data.length; offset += BLE_CHUNK_SIZE) {
            const chunk = data.slice(offset, offset + BLE_CHUNK_SIZE);
            if (characteristic.properties.writeWithoutResponse) {
                await characteristic.writeValueWithoutResponse(chunk);
            } else {
                await characteristic.writeValue(chunk);
            }
            if (offset + BLE_CHUNK_SIZE < data.length) {
                await wait(BLE_CHUNK_DELAY_MS);
            }
        }
    }

    private async releaseSerial(): Promise<void> {
        if (this.serialWriter) {
            try {
                this.serialWriter.releaseLock();
            } catch {
                // Writer may already be released after a disconnect.
            }
            this.serialWriter = null;
        }

        if (this.serialPort) {
            try {
                await this.serialPort.close();
            } catch {
                // Port may already be closed by the browser.
            }
            this.serialPort = null;
        }
    }

    private detachBluetoothDisconnectHandler(): void {
        if (this.bluetoothDevice && this.disconnectHandler) {
            this.bluetoothDevice.removeEventListener(
                "gattserverdisconnected",
                this.disconnectHandler,
            );
        }
        this.disconnectHandler = null;
    }

    private remember(
        transport: PrinterTransport,
        deviceName: string,
        bluetoothDeviceId: string | null = null,
    ): void {
        const prefs = loadPrinterPreferences();
        savePrinterPreferences({
            ...prefs,
            transport,
            lastDeviceName: deviceName,
            bluetoothDeviceId:
                transport === "bluetooth" ? (bluetoothDeviceId ?? prefs.bluetoothDeviceId) : null,
        });
        this.setState({ transport, deviceName });
    }

    private setState(patch: Partial<PrinterConnectionState>): void {
        this.state = { ...this.state, ...patch };
        const snapshot = this.getState();
        this.listeners.forEach((listener) => listener(snapshot));
    }
}

async function findWritableCharacteristic(
    server: NonNullable<BluetoothDevice["gatt"]>,
): Promise<BluetoothRemoteGATTCharacteristic | null> {
    const services = await collectServices(server);
    let fallback: BluetoothRemoteGATTCharacteristic | null = null;

    for (const service of services) {
        let characteristics: BluetoothRemoteGATTCharacteristic[] = [];
        try {
            characteristics = await service.getCharacteristics();
        } catch {
            continue;
        }

        for (const characteristic of characteristics) {
            if (characteristic.properties.writeWithoutResponse) {
                return characteristic;
            }
            if (characteristic.properties.write && !fallback) {
                fallback = characteristic;
            }
        }
    }

    return fallback;
}

async function collectServices(
    server: NonNullable<BluetoothDevice["gatt"]>,
): Promise<BluetoothRemoteGATTService[]> {
    try {
        return await server.getPrimaryServices();
    } catch {
        const found: BluetoothRemoteGATTService[] = [];
        for (const uuid of PRINTER_SERVICES) {
            try {
                found.push(await server.getPrimaryService(uuid));
            } catch {
                // Service not advertised by this printer.
            }
        }

        return found;
    }
}

function wait(ms: number): Promise<void> {
    return new Promise((resolve) => {
        window.setTimeout(resolve, ms);
    });
}

export function printerErrorMessage(error: unknown, fallback = "Printer belum merespons."): string {
    if (error instanceof DOMException) {
        if (error.name === "NotFoundError") {
            return "Pemilihan printer dibatalkan.";
        }
        if (error.name === "NotAllowedError" || error.name === "SecurityError") {
            return "Browser memblokir akses printer. Gunakan Chrome atau Edge, lalu izinkan Bluetooth atau port.";
        }
        if (error.name === "NetworkError" || error.name === "InvalidStateError") {
            return "Koneksi printer terputus. Dekatkan printer lalu hubungkan lagi.";
        }
        if (error.message) return error.message;
    }
    if (error instanceof Error && error.message) {
        return error.message;
    }

    return fallback;
}

export const receiptPrinter = new ReceiptPrinterClient();
