/// <reference types="vite/client" />

interface ImportMetaEnv {
    readonly VITE_APP_NAME?: string;
    readonly VITE_CHRISTMAS_THEME?: string;
}

interface ImportMeta {
    readonly env: ImportMetaEnv;
}
