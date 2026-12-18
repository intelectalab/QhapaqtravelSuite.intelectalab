"use client";

import { Pencil } from "lucide-react";
import { useActionState, useState } from "react";
import { changeAdminEmail, type AdminEmailState } from "@/app/plataforma/actions";
import { RowIcon } from "@/components/table/RowActions";
import { Button } from "@/components/ui/Button";
import { SidePanel } from "@/components/ui/SidePanel";
import { TextArea } from "@/components/ui/TextArea";
import { TextField } from "@/components/ui/TextField";
import { toast } from "@/components/ui/Toast";
import { FormError } from "@/features/auth/AuthForms";
import type { TenantAdmin } from "@/lib/platform";

const initial: AdminEmailState = { message: null, done: false, sent: null };

const SENT_TOAST = {
  invitacion: (email: string) => `Correo cambiado. La invitación se envió a ${email}.`,
  aviso: (email: string) => `Correo cambiado. Avisamos al correo anterior y a ${email}.`,
};

const pendingInvite = (admin: TenantAdmin) => admin.status === "pendiente";

export function TenantAdminEmailAction({ tenant, admin }: { tenant: string; admin: TenantAdmin }) {
  const [open, setOpen] = useState(false);
  const [email, setEmail] = useState("");
  const [reason, setReason] = useState("");
  const [state, action, pending] = useActionState(async (previous: AdminEmailState, form: FormData) => {
    const result = await changeAdminEmail(previous, form);
    if (result.done) {
      setOpen(false);
      toast(result.sent ? SENT_TOAST[result.sent](String(form.get("email")).trim().toLowerCase()) : "Correo cambiado.");
      setEmail("");
      setReason("");
    }
    return result;
  }, initial);
  const formId = `admin-email-${tenant}-${admin.code}`;

  return (
    <>
      <RowIcon tone="neutral" label={`Cambiar el correo de ${admin.name}`} icon={<Pencil size={15} />} onClick={() => setOpen(true)} />
      <SidePanel
        open={open}
        onOpenChange={setOpen}
        title={`Cambiar el correo de ${admin.name}`}
        description={
          pendingInvite(admin)
            ? "Todavía no acepta su invitación: la anterior se anula y le llega una nueva al correo nuevo."
            : "Sus sesiones abiertas se cierran. Desde ahora ingresa con el correo nuevo y su misma contraseña; avisamos a ambos correos."
        }
        footer={
          <>
            <Button variant="ghost" onClick={() => setOpen(false)}>
              Cancelar
            </Button>
            <Button type="submit" form={formId} variant="primary" disabled={pending}>
              {pending ? "Un momento…" : "Cambiar correo"}
            </Button>
          </>
        }
      >
        <form id={formId} action={action} className="flex flex-col gap-4">
          <FormError message={state.message} />
          <input type="hidden" name="tenant" value={tenant} />
          <input type="hidden" name="admin" value={admin.code} />
          <TextField label="Correo actual" value={admin.email} readOnly disabled />
          <TextField
            label="Correo nuevo"
            name="email"
            type="email"
            required
            maxLength={190}
            autoComplete="off"
            placeholder="nombre@agencia.pe"
            value={email}
            onChange={(event) => setEmail(event.target.value)}
            tip="No puede ser el de otro usuario de la plataforma. Si el correo de la agencia o el de facturación eran el anterior, también se actualizan."
            autoFocus
          />
          <TextArea label="Motivo" name="reason" required minLength={5} maxLength={500} placeholder="Por ejemplo: la agencia cambió de dominio de correo." value={reason} onChange={(event) => setReason(event.target.value)} hint="Queda en el historial de la agencia y en la auditoría de la plataforma." />
        </form>
      </SidePanel>
    </>
  );
}
