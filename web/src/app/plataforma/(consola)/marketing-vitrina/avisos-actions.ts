"use server";

import { revalidatePath } from "next/cache";
import { type ConsoleResult, platformSend } from "@/lib/server/platformConsole";

const text = (form: FormData, name: string) => String(form.get(name) ?? "").trim();

export async function saveCommentNotice(_state: ConsoleResult, form: FormData): Promise<ConsoleResult> {
  const result = await platformSend("/landing/comment-notice", "PUT", { recipients: text(form, "recipients"), minutes: Number(text(form, "minutes") || 30) }, "No pudimos guardar el aviso de comentarios.", () => "Aviso de comentarios actualizado.");
  if (result.done) revalidatePath("/plataforma/marketing-vitrina/comentarios");
  return result;
}

export async function saveNewsletterSettings(_state: ConsoleResult, form: FormData): Promise<ConsoleResult> {
  const result = await platformSend("/landing/newsletter-settings", "PUT", { note: text(form, "note") || null, max_posts: Number(text(form, "max_posts") || 6) }, "No pudimos guardar el boletín.", () => "Boletín actualizado.");
  if (result.done) revalidatePath("/plataforma/marketing-vitrina/boletin");
  return result;
}
