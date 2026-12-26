"use server";

import { revalidatePath } from "next/cache";
import { apiFetch } from "@/lib/server/api";

export interface OpsState {
  message: string | null;
  done: boolean;
  code?: string;
}

type Method = "POST" | "PATCH" | "PUT" | "DELETE";

interface Step {
  path: (id: string, form: FormData) => string | null;
  method: Method;
  fields?: string[];
  lists?: string[];
  flags?: string[];
  aliases?: Record<string, string>;
  failure: string;
}

const id = (value: string) => encodeURIComponent(value);

const ORDER_ACTIONS: Record<string, string> = { pendiente_asignacion: "to-assignment", asignada: "mark-assigned", confirmada: "confirm", en_ejecucion: "start", completada: "close" };

const orderAction = (code: string, form: FormData) => {
  const action = ORDER_ACTIONS[String(form.get("status") ?? "")];
  return action ? `/ops/orders/${id(code)}/${action}` : null;
};

const STEPS: Record<string, Step> = {
  order_create: { path: () => "/ops/orders", method: "POST", fields: ["reservation_id", "coordinator_id"], aliases: { reservation_id: "reservation_code" }, failure: "No pudimos crear la orden." },
  order_update: { path: (code) => `/ops/orders/${id(code)}`, method: "PATCH", fields: ["coordinator_id"], failure: "No pudimos guardar el coordinador." },
  order_status: { path: orderAction, method: "POST", failure: "No pudimos cambiar el estado." },
  task_add: { path: (code) => `/ops/orders/${id(code)}/tasks`, method: "POST", fields: ["title"], failure: "No pudimos agregar la tarea." },
  task_toggle: { path: (task) => `/ops/order-tasks/${id(task)}`, method: "PATCH", flags: ["done"], failure: "No pudimos actualizar la tarea." },
  task_delete: { path: (task) => `/ops/order-tasks/${id(task)}`, method: "DELETE", failure: "No pudimos eliminar la tarea." },
  assign: { path: (assignment) => `/ops/assignments/${id(assignment)}/resources`, method: "PUT", fields: ["guide_id", "driver_id", "vehicle_id"], lists: ["notify"], flags: ["ack_warnings"], failure: "No pudimos asignar los recursos." },
  assign_checkins: { path: (assignment) => `/ops/assignments/${id(assignment)}/checkins`, method: "PUT", lists: ["passenger_ids"], failure: "No pudimos registrar el check-in." },
  rooming_prefill: { path: () => "/ops/rooming/prefill", method: "POST", fields: ["reservation"], failure: "No pudimos prellenar la lista de habitaciones." },
  assign_confirm: { path: (assignment) => `/ops/assignments/${id(assignment)}/confirm`, method: "POST", failure: "No pudimos registrar la confirmación." },
  shared_assign: { path: (code) => `/ops/shared-departures/${id(code)}/resources`, method: "PUT", fields: ["guide_id", "driver_id", "vehicle_id"], lists: ["notify"], flags: ["ack_warnings"], failure: "No pudimos asignar los recursos a la salida." },
  shared_release: { path: (code) => `/ops/shared-departures/${id(code)}/release`, method: "POST", failure: "No pudimos liberar los recursos de la salida." },
  shared_confirm: { path: (code) => `/ops/shared-departures/${id(code)}/confirm`, method: "POST", failure: "No pudimos registrar la confirmación." },
  shared_update: { path: (code) => `/ops/shared-departures/${id(code)}`, method: "PATCH", fields: ["status", "min_pax", "language", "meeting_point", "shared_cost", "cost_currency", "notes"], failure: "No pudimos guardar la salida." },
  shared_split: { path: (code) => `/ops/shared-departures/${id(code)}/split`, method: "POST", lists: ["assignment_ids"], failure: "No pudimos dividir la salida." },
  shared_move: { path: (assignment) => `/ops/assignments/${id(assignment)}/shared-departure`, method: "PUT", fields: ["departure"], flags: ["ack_warnings"], failure: "No pudimos mover la reserva." },
  assignment_pickup: { path: (assignment) => `/ops/assignments/${id(assignment)}/pickup`, method: "PUT", fields: ["pickup_point", "pickup_address", "pickup_time"], failure: "No pudimos guardar el recojo." },
  assign_release: { path: (assignment) => `/ops/assignments/${id(assignment)}/release`, method: "POST", failure: "No pudimos liberar los recursos." },
  alternative_accept: { path: (response) => `/ops/supplier-responses/${id(response)}/accept`, method: "POST", fields: ["confirmation_code", "note"], failure: "No pudimos aceptar la alternativa." },
  alternative_reject: { path: (response) => `/ops/supplier-responses/${id(response)}/reject`, method: "POST", fields: ["note"], failure: "No pudimos registrar la respuesta." },
  guide_save: { path: (resource) => (resource ? `/ops/resources/guide/${id(resource)}` : "/ops/resources/guide"), method: "POST", fields: ["full_name", "license_number", "rating", "phone", "status", "user_id"], lists: ["languages", "specialties"], failure: "No pudimos guardar el guía." },
  specialty_save: { path: (specialty) => (specialty ? `/ops/guide-specialties/${id(specialty)}` : "/ops/guide-specialties"), method: "POST", fields: ["name", "description"], failure: "No pudimos guardar la especialidad." },
  specialty_delete: { path: (specialty) => `/ops/guide-specialties/${id(specialty)}`, method: "DELETE", failure: "No pudimos dar de baja la especialidad." },
  driver_save: { path: (resource) => (resource ? `/ops/resources/driver/${id(resource)}` : "/ops/resources/driver"), method: "POST", fields: ["full_name", "license_number", "license_class", "license_expires_on", "phone", "status", "user_id"], failure: "No pudimos guardar el conductor." },
  vehicle_save: { path: (resource) => (resource ? `/ops/resources/vehicle/${id(resource)}` : "/ops/resources/vehicle"), method: "POST", fields: ["plate", "vehicle_type", "capacity", "provider_id", "soat_expires_on", "status"], failure: "No pudimos guardar el vehículo." },
  resource_archive: { path: (target) => `/ops/resources/${target}`, method: "DELETE", failure: "No pudimos dar de baja el recurso." },
  rooming_create: { path: () => "/ops/rooming-lists", method: "POST", fields: ["reservation_code", "hotel_id", "check_in", "check_out"], failure: "No pudimos crear la lista de habitaciones." },
  rooming_delete: { path: (list) => `/ops/rooming-lists/${id(list)}`, method: "DELETE", failure: "No pudimos eliminar la lista de habitaciones." },
  room_save: { path: (target) => `/ops/rooming-lists/${target}`, method: "POST", fields: ["room_number", "room_type", "status"], lists: ["passenger_ids"], failure: "No pudimos guardar la habitación." },
  room_delete: { path: (target) => `/ops/rooming-lists/${target}`, method: "DELETE", failure: "No pudimos eliminar la habitación." },
  rooming_confirm: { path: (list) => `/ops/rooming-lists/${id(list)}/confirm`, method: "POST", failure: "No pudimos confirmar la lista de habitaciones." },
  rooming_send: { path: (list) => `/ops/rooming-lists/${id(list)}/send`, method: "POST", fields: ["channel", "recipient_email", "recipient_name", "note"], failure: "No pudimos enviarla al hotel." },
  voucher_issue: { path: () => "/ops/vouchers", method: "POST", fields: ["service_code", "provider_id", "note"], failure: "No pudimos emitir el voucher." },
  voucher_version: { path: (code) => `/ops/vouchers/${id(code)}/versions`, method: "POST", fields: ["reason"], failure: "No pudimos emitir la nueva versión." },
  voucher_redeem: { path: (code) => `/ops/vouchers/${id(code)}/redeem`, method: "POST", failure: "No pudimos marcarlo como utilizado." },
  voucher_void: { path: (code) => `/ops/vouchers/${id(code)}/void`, method: "POST", fields: ["reason"], failure: "No pudimos anular el voucher." },
  feedback_incident: { path: (code) => `/pax-feedback/${id(code)}/incident`, method: "POST", fields: ["title", "type", "severity", "description"], failure: "No pudimos crear la incidencia." },
  incident_create: { path: () => "/ops/incidents", method: "POST", fields: ["order_code", "type", "severity", "title", "description", "assignee_id"], failure: "No pudimos registrar la incidencia." },
  incident_update: { path: (code) => `/ops/incidents/${id(code)}`, method: "PATCH", fields: ["type", "severity", "title", "description", "assignee_id"], failure: "No pudimos guardar los cambios." },
  incident_take: { path: (code) => `/ops/incidents/${id(code)}/take`, method: "POST", failure: "No pudimos tomar la incidencia." },
  incident_resolve: { path: (code) => `/ops/incidents/${id(code)}/resolve`, method: "POST", fields: ["resolution"], failure: "No pudimos registrar la resolución." },
  incident_close: { path: (code) => `/ops/incidents/${id(code)}/close`, method: "POST", fields: ["comment"], failure: "No pudimos cerrar la incidencia." },
  incident_reopen: { path: (code) => `/ops/incidents/${id(code)}/reopen`, method: "POST", fields: ["reason"], failure: "No pudimos reabrir la incidencia." },
  incident_comment: { path: (code) => `/ops/incidents/${id(code)}/comments`, method: "POST", fields: ["message"], failure: "No pudimos guardar el comentario." },
  noshow_register: { path: (service) => `/ops/reservation-services/${id(service)}/no-shows`, method: "POST", fields: ["note"], lists: ["passenger_ids"], failure: "No pudimos registrar el no-show." },
  noshow_note: { path: (noShow) => `/ops/no-shows/${id(noShow)}`, method: "PATCH", fields: ["note"], failure: "No pudimos guardar la nota." },
  noshow_void: { path: (noShow) => `/ops/no-shows/${id(noShow)}`, method: "DELETE", fields: ["reason"], failure: "No pudimos anular el no-show." },
  service_complete: { path: (service) => `/ops/reservation-services/${id(service)}/complete`, method: "POST", fields: ["note"], failure: "No pudimos marcar el servicio como completado." },
  evidence_remove: { path: (evidence) => `/ops/evidences/${id(evidence)}`, method: "DELETE", fields: ["reason"], failure: "No pudimos retirar la evidencia." },
  device_revoke: { path: (device) => `/ops/mobile-devices/${id(device)}/revoke`, method: "POST", failure: "No pudimos desactivar el teléfono." },
  doc_validate:{ path: (target) => `/reservations/${target}/validate`, method: "POST", fields: ["doc_number", "expiry_date"], failure: "No pudimos validar el documento." },
  doc_observe: { path: (target) => `/reservations/${target}/observe`, method: "POST", fields: ["reason"], failure: "No pudimos registrar la observación." },
};

const EVIDENCE_TARGETS: Record<string, (code: string) => string> = {
  order: (code) => `/ops/orders/${id(code)}/evidences/upload`,
  incident: (code) => `/ops/incidents/${id(code)}/evidences/upload`,
};

const EVIDENCE_MAX_BYTES = 10 * 1024 * 1024;

export async function uploadEvidence(scope: string, target: string, form: FormData): Promise<OpsState> {
  const path = EVIDENCE_TARGETS[scope]?.(target);
  const file = form.get("file");
  if (!path) return { message: "Acción no disponible.", done: false };
  if (!(file instanceof File) || file.size === 0) return { message: "Elige el archivo de la evidencia.", done: false };
  if (file.size > EVIDENCE_MAX_BYTES) return { message: `${file.name} pesa más de 10 MB.`, done: false };
  const payload = new FormData();
  payload.set("file", file, file.name);
  const service = form.get("reservation_service_id");
  if (scope === "order" && typeof service === "string" && service !== "") payload.set("reservation_service_id", service);
  const result = await apiFetch(path, { method: "POST", form: payload });
  if (!result.ok) {
    const firstError = result.error?.errors ? Object.values(result.error.errors)[0]?.[0] : undefined;
    return { message: firstError ?? result.error?.message ?? "No pudimos subir la evidencia.", done: false };
  }
  revalidatePath("/", "layout");
  return { message: null, done: true };
}

const UPDATE_STEPS = new Set(["guide_save", "driver_save", "vehicle_save", "specialty_save"]);

export async function opsStep(_state: OpsState, form: FormData): Promise<OpsState> {
  const name = String(form.get("step") ?? "");
  const step = STEPS[name];
  if (!step) return { message: "Acción no disponible.", done: false };
  const target = String(form.get("target") ?? "");
  const path = step.path(target, form);
  if (!path) return { message: "Acción no disponible.", done: false };
  const body: Record<string, unknown> = {};
  for (const field of step.fields ?? []) {
    const raw = form.get(field);
    if (typeof raw === "string") body[field] = raw.trim() === "" ? null : raw.trim();
  }
  for (const list of step.lists ?? []) {
    body[list] = form.getAll(list).filter((value): value is string => typeof value === "string" && value !== "");
  }
  for (const flag of step.flags ?? []) {
    const raw = form.get(flag);
    body[flag] = raw === "1" || raw === "on" || raw === "true";
  }
  const version = form.get("lock_version");
  if (typeof version === "string" && version !== "") body.lock_version = version;
  const aliases = step.aliases ?? {};
  const named = Object.fromEntries(Object.entries(body).map(([field, value]) => [aliases[field] ?? field, value]));
  const method = UPDATE_STEPS.has(name) && target ? "PATCH" : name === "room_save" && form.get("room") ? "PUT" : step.method;
  const result = await apiFetch<{ code?: string }>(path, { method, body: method === "DELETE" && Object.keys(named).length === 0 ? undefined : named });
  if (!result.ok) {
    const firstError = result.error?.errors ? Object.values(result.error.errors)[0]?.[0] : undefined;
    return { message: firstError ?? result.error?.message ?? step.failure, done: false };
  }
  revalidatePath("/", "layout");
  if (name === "feedback_incident") revalidatePath("/", "layout");
  if (name === "device_revoke") revalidatePath("/", "layout");
  return { message: null, done: true, code: result.data?.code };
}
