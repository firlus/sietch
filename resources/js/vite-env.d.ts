/// <reference types="vite/client" />

interface Window {
    SietchConfig: {
        reverb: { key: string; host: string; port: number; scheme: 'http' | 'https' };
    };
}
