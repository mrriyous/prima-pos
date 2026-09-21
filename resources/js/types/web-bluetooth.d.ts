export type BluetoothServiceUUID = number | string;

export type BluetoothRequestDeviceFilter = {
    services?: BluetoothServiceUUID[];
    name?: string;
    namePrefix?: string;
};

export type BluetoothRequestDeviceOptions =
    | {
          filters: BluetoothRequestDeviceFilter[];
          optionalServices?: BluetoothServiceUUID[];
      }
    | {
          acceptAllDevices: true;
          optionalServices?: BluetoothServiceUUID[];
      };

export interface BluetoothRemoteGATTCharacteristic {
    properties: {
        write: boolean;
        writeWithoutResponse: boolean;
    };
    writeValue(value: BufferSource): Promise<void>;
    writeValueWithoutResponse(value: BufferSource): Promise<void>;
}

export interface BluetoothRemoteGATTService {
    getCharacteristics(): Promise<BluetoothRemoteGATTCharacteristic[]>;
}

export interface BluetoothRemoteGATTServer {
    readonly connected: boolean;
    connect(): Promise<BluetoothRemoteGATTServer>;
    disconnect(): void;
    getPrimaryServices(): Promise<BluetoothRemoteGATTService[]>;
    getPrimaryService(service: BluetoothServiceUUID): Promise<BluetoothRemoteGATTService>;
}

export interface BluetoothDevice extends EventTarget {
    readonly id: string;
    readonly name?: string;
    readonly gatt?: BluetoothRemoteGATTServer;
    watchAdvertisements?: (options?: { signal?: AbortSignal }) => Promise<void>;
}

export interface Bluetooth {
    getAvailability(): Promise<boolean>;
    getDevices(): Promise<BluetoothDevice[]>;
    requestDevice(options?: BluetoothRequestDeviceOptions): Promise<BluetoothDevice>;
}

export interface SerialPort {
    readonly readable: ReadableStream<Uint8Array> | null;
    readonly writable: WritableStream<Uint8Array> | null;
    open(options: { baudRate: number }): Promise<void>;
    close(): Promise<void>;
}

export interface Serial {
    getPorts(): Promise<SerialPort[]>;
    requestPort(): Promise<SerialPort>;
}

declare global {
    interface Navigator {
        bluetooth?: Bluetooth;
        serial?: Serial;
    }
}

export {};
