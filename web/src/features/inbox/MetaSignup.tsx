"use client";

import { CheckCircle2, LogIn, QrCode } from "lucide-react";
import { useEffect, useRef, useState } from "react";
import { Button } from "@/components/ui/Button";

type FacebookLogin = { authResponse?: { code?: string } | null; status?: string };

type FacebookSdk = {
  init: (options: { appId: string; autoLogAppEvents: boolean; xfbml: boolean; version: string }) => void;
  login: (callback: (response: FacebookLogin) => void, options: Record<string, unknown>) => void;
};

declare global {
  interface Window {
    FB?: FacebookSdk;
    fbAsyncInit?: () => void;
  }
}

const SDK_URL = "https://connect.facebook.net/es_LA/sdk.js";

const COEXISTENCE = "whatsapp_business_app_onboarding";

const META_ORIGIN =/^https:\/\/(www|web|business)\.facebook\.com$/;

export type SignupResult = { code: string; wabaId: string; phoneNumberId: string };

export function parseSignupMessage(origin: string, data: unknown): { event: string; wabaId: string | null; phoneNumberId: string | null } | null {
  if (!META_ORIGIN.test(origin)) return null;
  let payload: unknown = data;
  if (typeof data === "string") {
    try {
      payload = JSON.parse(data);
    } catch {
      return null;
    }
  }
  if (!payload || typeof payload !== "object") return null;
  const message = payload as { type?: unknown; event?: unknown; data?: { waba_id?: unknown; phone_number_id?: unknown } };
  if (message.type !== "WA_EMBEDDED_SIGNUP") return null;
  return {
    event: String(message.event ?? ""),
    wabaId: typeof message.data?.waba_id === "string" ? message.data.waba_id : null,
    phoneNumberId: typeof message.data?.phone_number_id === "string" ? message.data.phone_number_id : null,
  };
}

function loadSdk(appId: string, version: string): Promise<FacebookSdk> {
  if (window.FB) return Promise.resolve(window.FB);
  return new Promise((resolve, reject) => {
    window.fbAsyncInit = () => {
      if (!window.FB) return reject(new Error("sdk"));
      window.FB.init({ appId, autoLogAppEvents: true, xfbml: false, version });
      resolve(window.FB);
    };
    const script = document.createElement("script");
    script.src = SDK_URL;
    script.async = true;
    script.defer = true;
    script.crossOrigin = "anonymous";
    script.onerror = () => reject(new Error("sdk"));
    document.body.appendChild(script);
  });
}

export function MetaSignup({ appId, configId, version, formId }: { appId: string; configId: string; version: string; formId: string }) {
  const [state, setState] = useState<"idle" | "open" | "ready" | "error">("idle");
  const [message, setMessage] = useState<string | null>(null);
  const [result, setResult] = useState<SignupResult | null>(null);
  const session = useRef<{ wabaId: string | null; phoneNumberId: string | null }>({ wabaId: null, phoneNumberId: null });

  useEffect(() => {
    const listener = (event: MessageEvent) => {
      const parsed = parseSignupMessage(event.origin, event.data);
      if (!parsed) return;
      if (parsed.event === "CANCEL") {
        setState("idle");
        setMessage("Cerraste la ventana de Meta antes de terminar.");
        return;
      }
      if (parsed.wabaId) session.current.wabaId = parsed.wabaId;
      if (parsed.phoneNumberId) session.current.phoneNumberId = parsed.phoneNumberId;
    };
    window.addEventListener("message", listener);
    return () => window.removeEventListener("message", listener);
  }, []);

  useEffect(() => {
    if (result) document.getElementById(formId)?.closest("form")?.requestSubmit();
  }, [result, formId]);

  const open = async (featureType: string) => {
    setMessage(null);
    setState("open");
    try {
      const sdk = await loadSdk(appId, version);
      sdk.login(
        (response) => {
          const code = response.authResponse?.code;
          const { wabaId, phoneNumberId } = session.current;
          if (!code) {
            setState("idle");
            setMessage("Meta no terminó el registro. Vuelve a intentarlo.");
            return;
          }
          if (!wabaId || !phoneNumberId) {
            setState("error");
            setMessage("Meta no indicó el número elegido. Vuelve a intentarlo y elige un número al final.");
            return;
          }
          setResult({ code, wabaId, phoneNumberId });
          setState("ready");
        },
        { config_id: configId, response_type: "code", override_default_response_type: true, extras: { setup: {}, featureType, sessionInfoVersion: "3" } },
      );
    } catch {
      setState("error");
      setMessage("No se pudo abrir la ventana de Meta. Revisa que el navegador no bloquee ventanas emergentes.");
    }
  };

  return (
    <div className="grid gap-2">
      {state === "ready" ? (
        <p className="flex items-center gap-2 text-[13px] font-semibold text-ok">
          <CheckCircle2 size={15} />
          Conectando tu número…
        </p>
      ) : (
        <div className="grid gap-2 sm:grid-cols-2">
          <Button type="button" variant="primary" icon={<LogIn size={15} />} onClick={() => open("")} disabled={state === "open"}>
            Número nuevo
          </Button>
          <Button type="button" variant="secondary" icon={<QrCode size={15} />} onClick={() => open(COEXISTENCE)} disabled={state === "open"}>
            Ya uso WhatsApp Business
          </Button>
        </div>
      )}
      {state === "open" && <p className="text-[12.5px] text-fg-2">Termina el registro en la ventana de Meta.</p>}
      {message && <p className="text-[12.5px] text-bad">{message}</p>}
      <input type="hidden" name="code" value={result?.code ?? ""} />
      <input type="hidden" name="waba_id" value={result?.wabaId ?? ""} />
      <input type="hidden" name="phone_number_id" value={result?.phoneNumberId ?? ""} />
    </div>
  );
}
