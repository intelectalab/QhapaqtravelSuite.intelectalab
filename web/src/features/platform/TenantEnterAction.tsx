"use client";

import { LogIn } from "lucide-react";
import { useActionState, useState } from "react";
import { enterTenant, type StatusState } from "@/app/plataforma/actions";
import { RowIcon } from "@/components/table/RowActions";
import { Button } from "@/components/ui/Button";
import { SidePanel } from "@/components/ui/SidePanel";
import { TextArea } from "@/components/ui/TextArea";
import { FormError } from "@/features/auth/AuthForms";
import type { TenantSummary } from "@/lib/platform";

const initial: StatusState = { message: null, done: false };

export function TenantEnterAction({ tenant, iconOnly = false }: { tenant: TenantSummary; iconOnly?: boolean }) {
  const [open, setOpen] = useState(false);
  const [state, action, pending] = useActionState(enterTenant, initial);
  const formId = `tenant-enter-${tenant.code}`;

  if (tenant.status === "suspendido") return null;

  return (
    <>
      {iconOnly ? (
        <RowIcon tone="neutral" label={`Entrar a ${tenant.name}`} icon={<LogIn size={15} />} onClick={() => setOpen(true)} />
      ) : (
        <Button variant="primary" iconOnlyOnMobile icon={<LogIn size={16} />} onClick={() => setOpen(true)}>
          Entrar
        </Button>
      )}
      <SidePanel
        open={open}
        onOpenChange={setOpen}
        title={`Entrar a ${tenant.name}`}
        description="Verás y podrás cambiar todo lo que ve su administrador, durante 2 horas como máximo. Tu sesión de la consola sigue abierta."
        footer={
          <>
            <Button variant="ghost" onClick={() => setOpen(false)}>
              Cancelar
            </Button>
            <Button type="submit" form={formId} variant="primary" disabled={pending}>
              {pending ? "Entrando…" : "Entrar a la agencia"}
            </Button>
          </>
        }
      >
        <form id={formId} action={action} className="flex flex-col gap-4">
          <FormError message={state.message} />
          <input type="hidden" name="tenant" value={tenant.code} />
          <TextArea label="Motivo" name="reason" required minLength={5} maxLength={500} placeholder="Por ejemplo: la agencia pidió revisar una reserva que no cierra." hint="Lo leen los administradores de la agencia y queda en la auditoría, junto con lo que hagas." autoFocus />
        </form>
      </SidePanel>
    </>
  );
}
