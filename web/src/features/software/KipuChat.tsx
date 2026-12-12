"use client";

import { withProduct } from "@/lib/brand";
import { useProduct } from "@/components/shell/BrandMark";
import { ArrowLeft, ArrowUp, Headset, LoaderCircle, MessageCircle, MessageSquareText, X } from "lucide-react";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { type FormEvent, type ReactNode, useCallback, useEffect, useRef, useState } from "react";
import { askKipu, loadKipuChat, requestKipuHandoff } from "@/app/(software)/software/actions";
import { cn } from "@/lib/cn";
import { type ChatConfig, type ChatIntent, type ChatTurn, chatBlocks, chatTranscript, chatVisible, QUICK_REPLIES, questionsLeft, whatsappLink } from "@/lib/landing-chat";
import type { DemoOptions } from "@/lib/software";
import { SalesLeadForm } from "./SalesLeadForm";

const STORAGE_KEY = "kipu_chat";
const SESSION_KEY = "kipu_chat_session";
const LOAD_DELAY_MS = 3000;

type Ready = Extract<ChatConfig, { available: true }>;

interface Message extends ChatTurn {
  intent?: ChatIntent;
  handoff?: boolean;
  error?: boolean;
}

function restore(): Message[] {
  try {
    const raw = window.sessionStorage.getItem(STORAGE_KEY);
    const parsed: unknown = raw ? JSON.parse(raw) : [];
    return Array.isArray(parsed) ? (parsed as Message[]).filter((item) => (item.role === "user" || item.role === "assistant") && typeof item.text === "string") : [];
  } catch {
    return [];
  }
}

function sessionId(): string {
  try {
    const stored = window.sessionStorage.getItem(SESSION_KEY);
    if (stored) return stored;
    const created = window.crypto.randomUUID();
    window.sessionStorage.setItem(SESSION_KEY, created);
    return created;
  } catch {
    return window.crypto.randomUUID();
  }
}

function persist(messages: Message[]) {
  try {
    window.sessionStorage.setItem(STORAGE_KEY, JSON.stringify(messages));
  } catch {}
}

export function KipuChat() {
  const visible = chatVisible(usePathname());
  const [state, setState] = useState<{ config: Ready; options: DemoOptions | null } | null>(null);
  const requested = useRef(false);

  useEffect(() => {
    if (!visible || requested.current) return;
    const load = () => {
      if (requested.current) return;
      requested.current = true;
      void loadKipuChat().then((result) => {
        if (result.config.available) setState({ config: result.config, options: result.options });
      });
    };
    const timer = window.setTimeout(load, LOAD_DELAY_MS);
    window.addEventListener("pointerdown", load, { once: true });
    window.addEventListener("keydown", load, { once: true });
    return () => {
      window.clearTimeout(timer);
      window.removeEventListener("pointerdown", load);
      window.removeEventListener("keydown", load);
    };
  }, [visible]);

  return visible && state ? <ChatWidget config={state.config} options={state.options} /> : null;
}

function Bubble({ message }: { message: Message }) {
  const mine = message.role === "user";
  return (
    <div className={cn("flex animate-[rise-in_320ms_cubic-bezier(0.22,1,0.36,1)_backwards]", mine ? "justify-end" : "justify-start")}>
      <div className={cn("max-w-[86%] rounded-[18px] px-3.5 py-2.5 text-[13.5px] leading-relaxed", mine ? "rounded-br-[6px] bg-accent text-white" : message.error ? "rounded-bl-[6px] bg-[color-mix(in_srgb,var(--bad)_10%,transparent)] text-bad" : "rounded-bl-[6px] border border-line bg-surface-2 text-fg")}>
        {chatBlocks(message.text).map((block, index) =>
          block.kind === "list" ? (
            <ul key={index} className="my-1 grid gap-1 pl-4 [list-style:disc]">
              {block.items.map((item) => (
                <li key={item}>{item}</li>
              ))}
            </ul>
          ) : (
            <p key={index} className="[&+p]:mt-1.5">
              {block.text}
            </p>
          ),
        )}
      </div>
    </div>
  );
}

function Typing() {
  const product = useProduct();
  return (
    <div className="flex justify-start" aria-label={`${product.assistant} está escribiendo`}>
      <div className="flex items-center gap-1 rounded-[18px] rounded-bl-[6px] border border-line bg-surface-2 px-4 py-3.5">
        {[0, 160, 320].map((delay) => (
          <span key={delay} style={{ animationDelay: `${delay}ms` }} className="size-1.5 animate-bounce rounded-full bg-fg-3" />
        ))}
      </div>
    </div>
  );
}

function ActionCard({ title, text, children }: { title: string; text: string; children: ReactNode }) {
  return (
    <div className="rounded-[16px] border border-line bg-surface p-3.5 shadow-[var(--shadow-card)] animate-[rise-in_360ms_cubic-bezier(0.22,1,0.36,1)_backwards]">
      <p className="text-[13px] font-semibold text-fg">{title}</p>
      <p className="mt-1 text-[12.5px] leading-relaxed text-fg-2">{text}</p>
      <div className="mt-3 flex flex-wrap gap-2">{children}</div>
    </div>
  );
}

const pill = "inline-flex h-9 items-center gap-1.5 rounded-full px-3.5 text-[12.5px] font-semibold transition";

function ChatWidget({ config, options }: { config: Ready; options: DemoOptions | null }) {
  const product = useProduct();
  const [open, setOpen] = useState(false);
  const [messages, setMessages] = useState<Message[]>(restore);
  const [session] = useState(sessionId);
  const pathname = usePathname();
  const notified = useRef(false);
  const [draft, setDraft] = useState("");
  const [pending, setPending] = useState(false);
  const [lead, setLead] = useState<"demo" | "ventas" | null>(null);
  const launcher = useRef<HTMLButtonElement>(null);
  const input = useRef<HTMLInputElement>(null);
  const scroller = useRef<HTMLDivElement>(null);
  const welcome: Message = { role: "assistant", text: config.welcome };
  const conversation = [welcome, ...messages];
  const left = questionsLeft(messages, config.max_messages);
  const last = messages[messages.length - 1];
  const { handoff } = config;

  useEffect(() => {
    persist(messages);
    scroller.current?.scrollTo({ top: scroller.current.scrollHeight, behavior: "smooth" });
  }, [messages, pending]);

  const close = useCallback(() => {
    setOpen(false);
    launcher.current?.focus();
  }, []);

  useEffect(() => {
    if (!open) return;
    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") close();
    };
    document.addEventListener("keydown", onKey);
    if (!lead) input.current?.focus();
    return () => document.removeEventListener("keydown", onKey);
  }, [open, lead, close]);

  const askPerson = () => {
    if (notified.current || messages.length === 0) return;
    notified.current = true;
    void requestKipuHandoff(session);
  };

  const send = async (text: string) => {
    const question = text.trim();
    if (question === "" || pending || left <= 0) return;
    const next: Message[] = [...messages.filter((message) => !message.error), { role: "user", text: question.slice(0, config.message_max) }];
    setMessages(next);
    setDraft("");
    setPending(true);
    const result = await askKipu(session, question.slice(0, config.message_max), pathname ?? "/");
    setPending(false);
    setMessages(result.ok ? [...next, { role: "assistant", text: result.data.answer, intent: result.data.intent, handoff: result.data.handoff }] : [...next, { role: "assistant", text: result.message, error: true, handoff: true }]);
  };

  const submit = (event: FormEvent) => {
    event.preventDefault();
    void send(draft);
  };

  const quick = (reply: (typeof QUICK_REPLIES)[number]) => {
    if (reply.lead) {
      setMessages((current) => [...current, { role: "user", text: withProduct(reply.prompt, product) }, { role: "assistant", text: "Con gusto. Déjame tus datos y el equipo comercial coordina la demo contigo.", intent: "demo" }]);
      setLead("demo");
      return;
    }
    void send(withProduct(reply.prompt, product));
  };

  const wantsLead = last?.role === "assistant" && (last.intent === "demo" || last.intent === "ventas");
  const wantsPerson = last?.role === "assistant" && !wantsLead && (last.handoff || last.intent === "persona");
  const whatsapp = handoff.open_now && handoff.whatsapp ? whatsappLink(handoff.whatsapp, conversation, product.name) : null;

  const handoffCard = (
    <ActionCard title="Hablar con una persona" text={whatsapp ? `El equipo comercial está atendiendo ahora (${handoff.hours.toLowerCase()}).` : `Nuestro equipo atiende ${handoff.hours.toLowerCase()}. Deja tus datos y te respondemos en ${handoff.response_time}.`}>
      {whatsapp && (
        <a href={whatsapp} target="_blank" rel="noopener noreferrer" onClick={askPerson} className={cn(pill, "bg-ok text-white hover:brightness-110")}>
          <MessageSquareText size={14} />
          Escribir por WhatsApp
        </a>
      )}
      <button type="button" onClick={() => setLead("ventas")} className={cn(pill, whatsapp ? "border border-line text-fg hover:bg-surface-2" : "bg-accent text-white hover:brightness-110")}>
        {whatsapp ? "Prefiero que me escriban" : "Dejar mis datos"}
      </button>
    </ActionCard>
  );

  return (
    <>
      <button
        ref={launcher}
        type="button"
        onClick={() => setOpen((value) => !value)}
        aria-expanded={open}
        aria-controls="kipu-chat"
        aria-label={open ? `Cerrar el chat con ${product.assistant}` : `Abrir el chat con ${product.assistant}`}
        className={cn("group fixed bottom-5 right-5 z-40 grid size-14 place-items-center rounded-full bg-menu text-white shadow-[0_18px_40px_-14px_rgb(14_17_32/0.7)] ring-1 ring-white/10 transition duration-300 hover:-translate-y-0.5 hover:scale-105 animate-[pop-in_520ms_cubic-bezier(0.34,1.56,0.64,1)_backwards]", open && "max-sm:hidden")}
      >
        {open ? <X size={22} className="transition-transform duration-300 group-hover:rotate-90" /> : <MessageCircle size={23} className="transition-transform duration-300 group-hover:-rotate-6" />}
        {!open && messages.length === 0 && <span aria-hidden className="absolute right-1 top-1 size-3 rounded-full bg-brand ring-2 ring-menu" />}
      </button>

      {open && (
        <div
          id="kipu-chat"
          role="dialog"
          aria-modal="false"
          aria-labelledby="kipu-chat-title"
          className="fixed inset-0 z-50 flex flex-col overflow-hidden bg-surface sm:inset-auto sm:bottom-24 sm:right-5 sm:h-[min(620px,calc(100dvh-128px))] sm:w-[390px] sm:rounded-[24px] sm:border sm:border-line sm:shadow-[0_30px_80px_-30px_rgb(14_17_32/0.55)] animate-[rise-in_380ms_cubic-bezier(0.22,1,0.36,1)_backwards]"
        >
          <span aria-hidden className="brand-band absolute inset-x-0 top-0 h-1" />
          <header className="flex items-center gap-3 border-b border-line px-4 pb-3 pt-4">
            {lead ? (
              <button type="button" onClick={() => setLead(null)} aria-label="Volver a la conversación" className="grid size-9 place-items-center rounded-full text-fg-2 transition hover:bg-surface-2 hover:text-fg">
                <ArrowLeft size={18} />
              </button>
            ) : (
              <span className="relative grid size-10 flex-none place-items-center rounded-[13px] bg-menu text-[15px] font-bold text-white">
                K
                <span aria-hidden className="absolute -bottom-0.5 -right-0.5 size-3 rounded-full bg-ok ring-2 ring-surface" />
              </span>
            )}
            <div className="min-w-0 flex-1">
              <p id="kipu-chat-title" className="text-[15px] font-semibold text-fg">
                {lead ? (lead === "demo" ? "Agendar una demo" : "Hablar con ventas") : product.assistant}
              </p>
              <p className="text-[12px] text-fg-3">{lead ? `Te respondemos en ${handoff.response_time}` : `Asistente de ${product.name} · en línea`}</p>
            </div>
            <button type="button" onClick={close} aria-label="Cerrar el chat" className="grid size-9 place-items-center rounded-full text-fg-3 transition hover:rotate-90 hover:bg-surface-2 hover:text-fg">
              <X size={18} />
            </button>
          </header>

          {lead && options ? (
            <div className="flex-1 overflow-y-auto px-4 py-4">
              <SalesLeadForm key={lead} options={options} source="chatbot" intent={lead} transcript={chatTranscript(conversation, product.assistant)} chatSession={messages.length > 0 ? session : undefined} compact />
            </div>
          ) : (
            <>
              <div ref={scroller} className="flex-1 space-y-3 overflow-y-auto px-4 py-4" aria-live="polite">
                {conversation.map((message, index) => (
                  <Bubble key={index} message={message} />
                ))}
                {pending && <Typing />}
                {messages.length === 0 && (
                  <div className="flex flex-wrap gap-2 pt-1">
                    {QUICK_REPLIES.map((reply, index) => (
                      <button key={reply.label} type="button" onClick={() => quick(reply)} style={{ animationDelay: `${120 + index * 60}ms` }} className={cn(pill, "border border-line bg-surface text-fg hover:-translate-y-0.5 hover:border-accent hover:text-accent animate-[rise-in_360ms_cubic-bezier(0.22,1,0.36,1)_backwards]")}>
                        {reply.label}
                      </button>
                    ))}
                  </div>
                )}
                {!pending && wantsLead && options && (
                  <ActionCard title={last?.intent === "demo" ? "Agenda tu demo" : "Hablar con ventas"} text="Te pedimos nombre, correo y agencia para escribirte. Nunca te pediremos tarjetas ni contraseñas.">
                    <button type="button" onClick={() => setLead(last?.intent === "demo" ? "demo" : "ventas")} className={cn(pill, "bg-accent text-white hover:brightness-110")}>
                      Dejar mis datos
                    </button>
                  </ActionCard>
                )}
                {!pending && (wantsPerson || left <= 0) && options && handoffCard}
              </div>

              <div className="border-t border-line px-3 pb-3 pt-2.5">
                <form onSubmit={submit} className="flex items-center gap-1.5 rounded-[14px] border border-line bg-surface-2 p-1.5 focus-within:border-accent focus-within:ring-2 focus-within:ring-accent/15">
                  <label htmlFor="kipu-chat-input" className="sr-only">
                    Escribe tu pregunta
                  </label>
                  <input
                    ref={input}
                    id="kipu-chat-input"
                    value={draft}
                    onChange={(event) => setDraft(event.target.value)}
                    maxLength={config.message_max}
                    disabled={left <= 0}
                    autoComplete="off"
                    placeholder={left <= 0 ? "Llegaste al límite de preguntas" : "Pregunta por planes, módulos o la prueba"}
                    className="h-10 min-w-0 flex-1 bg-transparent px-2 text-[14px] text-fg outline-none placeholder:text-fg-3 disabled:cursor-not-allowed"
                  />
                  <button type="submit" disabled={pending || draft.trim() === "" || left <= 0} aria-label="Enviar" className="grid size-10 flex-none place-items-center rounded-[10px] bg-menu text-white transition hover:brightness-125 disabled:opacity-40">
                    {pending ? <LoaderCircle size={17} className="animate-spin" /> : <ArrowUp size={17} />}
                  </button>
                </form>
                <div className="mt-2 flex items-center justify-between gap-3 px-1 text-[11.5px] text-fg-3">
                  {options ? (
                    <button type="button" onClick={() => setLead("ventas")} className="inline-flex items-center gap-1 font-semibold text-fg-2 transition hover:text-accent">
                      <Headset size={13} />
                      Hablar con una persona
                    </button>
                  ) : (
                    <Link href="/software/contacto" className="inline-flex items-center gap-1 font-semibold text-fg-2 transition hover:text-accent">
                      <Headset size={13} />
                      Hablar con una persona
                    </Link>
                  )}
                  <span>{left <= 3 ? `${left} ${left === 1 ? "pregunta" : "preguntas"} más` : "Respuestas con IA"}</span>
                </div>
              </div>
            </>
          )}
        </div>
      )}
    </>
  );
}
