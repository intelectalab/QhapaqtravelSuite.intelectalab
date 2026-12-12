"use server";

import { productText } from "@/lib/server/brand";
import { revalidatePath } from "next/cache";
import { type ConsoleResult, platformSend } from "@/lib/server/platformConsole";

const BASE = "/plataforma/marketing-vitrina";

const done = (result: ConsoleResult) => {
  if (result.done) {
    revalidatePath(BASE, "layout");
  }
  return result;
};

const text = (form: FormData, name: string) => String(form.get(name) ?? "").trim();

const optional = (form: FormData, name: string) => text(form, name) || null;

const id = (form: FormData, name = "id") => encodeURIComponent(text(form, name));

export async function moderateComment(_state: ConsoleResult, form: FormData): Promise<ConsoleResult> {
  return done(await platformSend(`/landing/comments/${id(form)}/moderate`, "POST", { status: text(form, "status") }, "No pudimos moderar el comentario.", () => "Comentario actualizado."));
}

export async function replyComment(_state: ConsoleResult, form: FormData): Promise<ConsoleResult> {
  const published = await productText("Respuesta publicada como Equipo {producto}.");
  return done(await platformSend(`/landing/comments/${id(form)}/reply`, "POST", { body: text(form, "body") }, "No pudimos publicar la respuesta.", () => published));
}

export async function deleteComment(_state: ConsoleResult, form: FormData): Promise<ConsoleResult> {
  return done(await platformSend(`/landing/comments/${id(form)}`, "DELETE", {}, "No pudimos eliminar el comentario.", () => "Comentario eliminado."));
}

function popupBody(form: FormData) {
  return {
    name: text(form, "name"),
    trigger: text(form, "trigger"),
    kind: text(form, "kind"),
    pages: form.getAll("pages").map(String),
    freq_days: Number(text(form, "freq_days") || 7),
    eyebrow: optional(form, "eyebrow"),
    title: text(form, "title"),
    body: text(form, "body"),
    cta_label: text(form, "cta_label"),
    cta_href: optional(form, "cta_href"),
  };
}

export async function createPopup(_state: ConsoleResult, form: FormData): Promise<ConsoleResult> {
  return done(await platformSend("/landing/popups", "POST", popupBody(form), "No pudimos crear el popup.", () => "Popup creado en borrador. Actívalo cuando quieras mostrarlo."));
}

export async function updatePopup(_state: ConsoleResult, form: FormData): Promise<ConsoleResult> {
  return done(await platformSend(`/landing/popups/${id(form, "code")}`, "PATCH", popupBody(form), "No pudimos guardar el popup.", () => "Popup actualizado."));
}

export async function changePopupStatus(_state: ConsoleResult, form: FormData): Promise<ConsoleResult> {
  return done(await platformSend(`/landing/popups/${id(form, "code")}/status`, "POST", { status: text(form, "status") }, "No pudimos cambiar el estado.", () => (text(form, "status") === "activo" ? "Popup activo en la página." : "Popup pausado.")));
}

export async function deletePopup(_state: ConsoleResult, form: FormData): Promise<ConsoleResult> {
  return done(await platformSend(`/landing/popups/${id(form, "code")}`, "DELETE", {}, "No pudimos eliminar el popup.", () => "Popup eliminado."));
}
