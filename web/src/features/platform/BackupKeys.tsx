"use client";

import { useProduct } from "@/components/shell/BrandMark";
import { Check, Copy, KeyRound, LoaderCircle, RefreshCw, TriangleAlert } from "lucide-react";
import { useRouter } from "next/navigation";
import { useState, useTransition } from "react";
import { generateBackupKeys } from "@/app/plataforma/(consola)/respaldos/actions";
import { Button } from "@/components/ui/Button";
import { Card } from "@/components/ui/Card";
import { FieldError } from "@/components/ui/FieldError";
import { SidePanel } from "@/components/ui/SidePanel";
import { SOFT_TINT, TintCardTitle } from "@/components/ui/Tinted";
import { toast } from "@/components/ui/Toast";
import { cn } from "@/lib/cn";
import { formatDateTime } from "@/lib/format";
import type { DestinationOverview } from "@/lib/platformBackups";

export function BackupKeys({ keys }: { keys: DestinationOverview["keys"] }) {
  const product = useProduct();
  const router = useRouter();
  const [pending, start] = useTransition();
  const [message, setMessage] = useState<string | null>(null);
  const [confirming, setConfirming] = useState(false);
  const [privateKey, setPrivateKey] = useState<string | null>(null);

  const generate = (confirmReplace: boolean) =>
    start(async () => {
      const result = await generateBackupKeys(confirmReplace);
      if (result.needsConfirm) {
        setConfirming(true);
        return;
      }
      setMessage(result.done ? null : result.message);
      if (result.done && result.privateKey) {
        setConfirming(false);
        setPrivateKey(result.privateKey);
      }
    });

  return (
    <Card>
      <TintCardTitle icon={KeyRound} title="Claves de cifrado" aside={keys.configured ? "Configuradas" : "Sin claves"} />
      <p className="mb-3 text-[13px] text-fg-2">Las copias diarias salen del servidor cifradas con la clave pública. Para abrirlas hace falta la clave privada, que {product.name} no guarda: se muestra una sola vez al generarla.</p>
      {keys.configured && keys.public_key ? (
        <div className={cn("mb-3 rounded-[11px] px-3 py-2.5", SOFT_TINT)}>
          <p className="text-[11.5px] text-fg-3">Clave pública · generada el {keys.generated_at ? formatDateTime(keys.generated_at) : "—"}</p>
          <p className="break-all font-mono text-[12px]" data-testid="backup-public-key">{keys.public_key}</p>
        </div>
      ) : (
        <p className="mb-3 flex items-start gap-2 rounded-[11px] border border-bad/25 bg-bad/[0.07] px-3 py-2.5 text-[12.5px] text-bad">
          <TriangleAlert size={15} className="mt-px flex-none" />
          Sin claves, las copias que salen al destino externo se pueden leer sin contraseña.
        </p>
      )}
      <Button variant={keys.configured ? "secondary" : "primary"} size="sm" onClick={() => generate(false)} disabled={pending} data-testid="backup-keys-generate" icon={pending ? <LoaderCircle size={15} className="animate-spin" /> : keys.configured ? <RefreshCw size={15} /> : <KeyRound size={15} />}>
        {keys.configured ? "Reemplazar claves" : "Generar claves"}
      </Button>
      <FieldError message={message} />

      <SidePanel
        open={confirming}
        onOpenChange={setConfirming}
        title="Reemplazar las claves"
        description="Las copias nuevas usarán la clave nueva. Las que ya salieron siguen necesitando la clave privada anterior: no la borres."
        footer={
          <div className="flex justify-end gap-2">
            <Button variant="secondary" onClick={() => setConfirming(false)}>Cancelar</Button>
            <Button variant="primary" onClick={() => generate(true)} disabled={pending} data-testid="backup-keys-replace">Reemplazar</Button>
          </div>
        }
      >
        <p className="text-[13.5px] text-fg-2">Guarda la clave privada anterior junto con la fecha en que dejó de usarse. Así podrás abrir cualquier copia antigua que siga en el destino externo.</p>
      </SidePanel>

      {privateKey && (
        <PrivateKeyPanel
          privateKey={privateKey}
          onClose={() => {
            setPrivateKey(null);
            toast("Claves listas. Las próximas copias salen cifradas.", "ok");
            router.refresh();
          }}
        />
      )}
    </Card>
  );
}

export function PrivateKeyPanel({ privateKey, onClose }: { privateKey: string; onClose: () => void }) {
  const product = useProduct();
  const [saved, setSaved] = useState(false);
  const [copied, setCopied] = useState(false);
  const copy = async () => {
    await navigator.clipboard?.writeText(privateKey).catch(() => undefined);
    setCopied(true);
  };

  return (
    <SidePanel
      open
      onOpenChange={(open) => {
        if (!open && saved) onClose();
      }}
      title="Guarda la clave privada"
      description="Es la única vez que se muestra. Sin ella, las copias que salieron del servidor no se pueden abrir."
      footer={
        <div className="flex flex-col gap-3">
          <button type="button" role="checkbox" aria-checked={saved} onClick={() => setSaved((value) => !value)} data-testid="backup-key-saved" className="flex items-center gap-3 rounded-xl px-1 py-1 text-left text-[13.5px] font-medium">
            <span className={cn("grid h-6 w-6 flex-none place-items-center rounded-lg border-2 transition duration-200", saved ? "border-ok bg-ok text-white" : "border-line bg-surface hover:scale-110 hover:border-ok")}>{saved && <Check size={14} strokeWidth={3} />}</span>
            Ya la guardé fuera de {product.name}
          </button>
          <div className="flex justify-end">
            <Button variant="primary" onClick={onClose} disabled={!saved} data-testid="backup-key-close">Listo, cerrar</Button>
          </div>
        </div>
      }
    >
      <div className="flex flex-col gap-4">
        <div className={cn("rounded-[12px] px-3.5 py-3", SOFT_TINT)}>
          <p className="break-all font-mono text-[13px] font-semibold" data-testid="backup-private-key">{privateKey}</p>
        </div>
        <Button variant="secondary" size="sm" onClick={copy} icon={copied ? <Check size={15} /> : <Copy size={15} />} data-testid="backup-key-copy">
          {copied ? "Copiada" : "Copiar"}
        </Button>
        <ol className="flex flex-col gap-2 text-[13px] text-fg-2">
          <li>1. Guárdala en un gestor de contraseñas o en un papel en lugar seguro, fuera de este servidor.</li>
          <li>2. Para extraer una agencia o probar una copia cifrada, la consola te la pedirá; se usa en el momento y no se guarda.</li>
          <li>3. Si la pierdes, genera claves nuevas: las copias anteriores quedarán ilegibles.</li>
        </ol>
      </div>
    </SidePanel>
  );
}
