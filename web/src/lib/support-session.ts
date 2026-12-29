export const SUPPORT_EXIT = "/soporte/salir";

export const SUPPORT_BACK = "/plataforma/agencias";

export function supportReturn(tenantCode: string | null | undefined): string {
  return tenantCode ? `${SUPPORT_BACK}/${encodeURIComponent(tenantCode)}` : SUPPORT_BACK;
}
