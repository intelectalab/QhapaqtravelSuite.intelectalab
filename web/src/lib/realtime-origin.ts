export function realtimeOrigin(): string | null {
  const host = process.env.NEXT_PUBLIC_REVERB_HOST;
  if (!process.env.NEXT_PUBLIC_REVERB_APP_KEY || !host || !/^[a-z0-9.-]+$/i.test(host)) return null;
  const secure = (process.env.NEXT_PUBLIC_REVERB_SCHEME ?? "https") === "https";
  const port = process.env.NEXT_PUBLIC_REVERB_PORT ?? (secure ? "443" : "80");
  if (!/^\d{1,5}$/.test(port)) return null;
  return `${secure ? "wss" : "ws"}://${host}:${port}`;
}
