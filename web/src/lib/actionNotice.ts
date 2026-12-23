const FALLBACK = "Cambios guardados.";
const IRREGULAR: Record<string, string> = {
  convertir: "convirtió",
  pedir: "pidió",
  revertir: "revirtió",
  suprimir: "suprimió",
  probar: "probó",
};
const WITHOUT_NOTICE = new Set(["guardar", "dar", "volver", "pasar", "mantener", "revisar", "ver"]);

export function actionNotice(submitLabel: string): string {
  const verb = submitLabel.trim().split(/\s+/)[0]?.toLowerCase() ?? "";
  if (WITHOUT_NOTICE.has(verb) || !/^[a-záéíóúñ]{2,}(ar|er|ir)$/.test(verb)) return FALLBACK;
  const past = IRREGULAR[verb] ?? (verb.endsWith("ar") ? `${verb.slice(0, -2)}ó` : `${verb.slice(0, -2)}ió`);
  return `Se ${past} correctamente.`;
}
