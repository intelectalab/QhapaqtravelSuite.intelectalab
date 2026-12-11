"use client";

import { useEffect, useRef } from "react";

type RealtimeConfig = { enabled: boolean; channel?: string; event?: string };

type Frame = { event?: string; channel?: string; data?: unknown };

const RETRY_MS = [5_000, 15_000, 60_000];

function socketUrl(): string | null {
  const key = process.env.NEXT_PUBLIC_REVERB_APP_KEY;
  const host = process.env.NEXT_PUBLIC_REVERB_HOST;
  if (!key || !host) return null;
  const secure = (process.env.NEXT_PUBLIC_REVERB_SCHEME ?? "https") === "https";
  const port = process.env.NEXT_PUBLIC_REVERB_PORT ?? (secure ? "443" : "80");
  return `${secure ? "wss" : "ws"}://${host}:${port}/app/${encodeURIComponent(key)}?protocol=7&client=kipucontrol&version=1.0&flash=false`;
}

function parse(value: unknown): Record<string, unknown> {
  if (typeof value !== "string") return (value ?? {}) as Record<string, unknown>;
  try {
    return JSON.parse(value) as Record<string, unknown>;
  } catch {
    return {};
  }
}

export function useRealtimeNotice(authUrl: string | null, onNotice: () => void) {
  const notice = useRef(onNotice);
  useEffect(() => {
    notice.current = onNotice;
  }, [onNotice]);

  useEffect(() => {
    const url = socketUrl();
    if (!authUrl || !url || typeof WebSocket === "undefined") return;
    let socket: WebSocket | null = null;
    let timer: number | undefined;
    let attempt = 0;
    let closed = false;

    const connect = async () => {
      const config = (await fetch(authUrl, { cache: "no-store", headers: { Accept: "application/json" } })
        .then((response) => (response.ok ? response.json() : { enabled: false }))
        .catch(() => ({ enabled: false }))) as RealtimeConfig;
      if (closed || !config.enabled || !config.channel) return;
      const channel = config.channel;
      const expected = config.event ?? "notification.created";
      socket = new WebSocket(url);
      socket.onmessage = async (message) => {
        const frame = parse(message.data) as Frame;
        if (frame.event === "pusher:connection_established") {
          attempt = 0;
          const socketId = parse(frame.data).socket_id;
          const auth = (await fetch(authUrl, { method: "POST", cache: "no-store", headers: { "Content-Type": "application/json", Accept: "application/json" }, body: JSON.stringify({ socket_id: socketId, channel_name: channel }) })
            .then((response) => (response.ok ? response.json() : null))
            .catch(() => null)) as { auth?: string } | null;
          if (auth?.auth) socket?.send(JSON.stringify({ event: "pusher:subscribe", data: { channel, auth: auth.auth } }));
          else socket?.close();
          return;
        }
        if (frame.event === "pusher:ping") {
          socket?.send(JSON.stringify({ event: "pusher:pong", data: {} }));
          return;
        }
        if (frame.event === expected && frame.channel === channel) notice.current();
      };
      socket.onclose = () => {
        if (closed || attempt >= RETRY_MS.length) return;
        timer = window.setTimeout(connect, RETRY_MS[attempt]);
        attempt += 1;
      };
    };

    void connect();
    return () => {
      closed = true;
      window.clearTimeout(timer);
      socket?.close();
    };
  }, [authUrl]);
}
