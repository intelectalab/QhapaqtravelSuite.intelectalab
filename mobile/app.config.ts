/// <reference types="node" />
import { existsSync, readFileSync } from "fs";
import type { ConfigContext, ExpoConfig } from "expo/config";
import agencias from "./agencias.json";

const FIREBASE = "./google-services.json";

function firebasePara(paquete: string): string | undefined {
  if (!existsSync(FIREBASE)) return undefined;
  const datos = JSON.parse(readFileSync(FIREBASE, "utf8")) as { client?: { client_info?: { android_client_info?: { package_name?: string } } }[] };
  const incluye = (datos.client ?? []).some((cliente) => cliente.client_info?.android_client_info?.package_name === paquete);
  return incluye ? FIREBASE : undefined;
}

function conFirebase(config: ExpoConfig): ExpoConfig {
  const archivo = config.android?.package ? firebasePara(config.android.package) : undefined;
  return archivo ? { ...config, android: { ...config.android, googleServicesFile: archivo } } : config;
}

interface Agencia {
  name: string;
  siteKey: string;
  color: string;
}

type Plugin = NonNullable<ExpoConfig["plugins"]>[number];

const PERFILES: Record<string, Agencia> = agencias;

function pintar(plugin: Plugin, color: string): Plugin {
  if (!Array.isArray(plugin)) return plugin;
  const [nombre, opciones] = plugin as [string, Record<string, unknown>];
  if (nombre === "expo-notifications") return [nombre, { ...opciones, color }];
  if (nombre === "expo-splash-screen") return [nombre, { ...opciones, backgroundColor: color }];
  return plugin;
}

export default ({ config }: ConfigContext): ExpoConfig => {
  const codigo = (process.env.KIPU_AGENCIA ?? "").trim();
  const base = config as ExpoConfig;
  if (codigo === "") return conFirebase(base);

  const agencia = PERFILES[codigo];
  if (!agencia) throw new Error(`La agencia «${codigo}» no está en agencias.json.`);

  const paquete = `com.kipucontrol.${codigo.replace(/[^a-z0-9]/g, "")}`;

  return conFirebase({
    ...base,
    name: agencia.name,
    android: { ...base.android, package: paquete },
    ios: { ...base.ios, bundleIdentifier: paquete },
    plugins: (base.plugins ?? []).map((plugin) => pintar(plugin, agencia.color)),
    extra: { ...base.extra, agencia: codigo, siteKey: agencia.siteKey },
  });
};
