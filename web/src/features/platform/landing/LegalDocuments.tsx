"use client";

import { ArrowUpRight, Eye, Pencil, Send, Trash2, Undo2 } from "lucide-react";
import Link from "next/link";
import { discardLegalDraft, publishLegal, saveLegalDraft, withdrawLegal } from "@/app/plataforma/(consola)/personalizacion/web-actions";
import { Badge } from "@/components/ui/Badge";
import { Button } from "@/components/ui/Button";
import { Card, CardHeader } from "@/components/ui/Card";
import { PanelAction } from "@/components/ui/PanelAction";
import { SimpleTable } from "@/components/ui/SimpleTable";
import { TextArea } from "@/components/ui/TextArea";
import { ViewPanel } from "@/components/ui/ViewPanel";
import { legalDate, legalHref } from "@/features/software/content/legal";
import { LegalSections } from "@/features/software/LegalSections";
import { formatDate, formatDateTime } from "@/lib/format";
import { LANDING_EDIT_INITIAL, type LandingEditState, type LegalDocumentAdmin, type LegalOverview, type LegalVersionRow } from "@/lib/landing-site";
import { LegalDraftFields, LegalPublishFields } from "./LegalFields";

const COLUMNS = [{ header: "Versión" }, { header: "Estado" }, { header: "Rige desde" }, { header: "Qué cambia" }, { header: "Altas que la aceptaron", align: "right" as const }];

function Target({ item, version }: { item: LegalDocumentAdmin; version?: number }) {
  return (
    <>
      <input type="hidden" name="document" value={item.key} />
      {version !== undefined && <input type="hidden" name="lock_version" value={version} />}
    </>
  );
}

function versionState(item: LegalDocumentAdmin, row: LegalVersionRow) {
  if (row.status === "retirado") return <Badge tone="bad" dot={false}>Retirada</Badge>;
  if (row.version === item.current.version) return <Badge tone="ok" dot={false}>Vigente</Badge>;
  if (row.version === item.upcoming?.version) return <Badge tone="warn" dot={false}>Anunciada</Badge>;
  return <Badge tone="mute" dot={false}>Anterior</Badge>;
}

function versionNote(row: LegalVersionRow) {
  const published = row.published_at ? `Publicada el ${formatDateTime(row.published_at)}${row.published_by ? ` por ${row.published_by}` : ""}` : "Texto original";
  const notified = row.notified_at ? `Aviso a ${row.notified_tenants} ${row.notified_tenants === 1 ? "agencia" : "agencias"}` : null;
  return (
    <span className="block max-w-[44ch]">
      {row.note && <span className="block text-fg">{row.note}</span>}
      {row.withdrawn_reason && <span className="block text-bad">Retirada: {row.withdrawn_reason}</span>}
      <span className="block text-[12px] text-fg-3">{[published, notified].filter(Boolean).join(" · ")}</span>
    </span>
  );
}

function LegalCard({ item, data }: { item: LegalDocumentAdmin; data: LegalOverview }) {
  const { draft, upcoming, current } = item;

  return (
    <li data-testid={`legal:${item.key}`}>
      <Card>
        <CardHeader
          title={item.label}
          subtitle={`Versión ${current.version}, vigente desde el ${legalDate(current.effective_on)}.`}
          action={
            <span className="flex flex-none flex-wrap justify-end gap-1.5">
              {current.provisional && <Badge tone="warn" dot={false}>Provisional</Badge>}
              {draft && <Badge tone="t1" dot={false}>Con borrador</Badge>}
            </span>
          }
        />
        {upcoming && (
          <div role="note" className="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-tile border border-[color-mix(in_srgb,var(--warn)_40%,transparent)] bg-[color-mix(in_srgb,var(--warn)_9%,var(--surface))] px-4 py-3">
            <p className="min-w-0 flex-[1_1_280px] text-[13px] leading-relaxed text-fg-2">
              <b className="text-fg">
                La versión {upcoming.version} rige desde el {legalDate(upcoming.effective_on)}.
              </b>{" "}
              Hasta ese día puedes retirarla.
            </p>
            {data.can_manage && (
              <PanelAction<LandingEditState> label="Retirar" icon={<Undo2 size={14} />} size="sm" formId={`legal-withdraw-${item.key}`} title={`Retirar la versión ${upcoming.version}`} description={`Sigue vigente la ${current.version}. Avisamos a las mismas agencias.`} submitLabel="Retirar versión" successToast="Versión retirada." action={withdrawLegal} initial={LANDING_EDIT_INITIAL} testId={`legal-withdraw:${item.key}`}>
                {(state) => (
                  <>
                    <Target item={item} />
                    <input type="hidden" name="version" value={upcoming.version} />
                    <TextArea label="Motivo" name="reason" rows={3} required minLength={10} maxLength={300} error={state.errors.reason} hint="Lo leerán las agencias." />
                  </>
                )}
              </PanelAction>
            )}
          </div>
        )}
        <div className="mb-5 flex flex-wrap items-center gap-2">
          {data.can_manage && (
            <PanelAction<LandingEditState>
              label={draft ? "Editar borrador" : "Crear borrador"}
              icon={<Pencil size={14} />}
              size="sm"
              panelSize="large"
              formId={`legal-draft-${item.key}`}
              title={item.label}
              description="Guardas un borrador: la web no cambia hasta que lo publiques."
              submitLabel="Guardar borrador"
              successToast="Borrador guardado."
              action={saveLegalDraft}
              initial={LANDING_EDIT_INITIAL}
              testId={`legal-edit:${item.key}`}
            >
              {(state) => (
                <>
                  <Target item={item} version={draft?.lock_version ?? 0} />
                  <LegalDraftFields source={draft ?? current} errors={state.errors} />
                </>
              )}
            </PanelAction>
          )}
          {draft && (
            <>
              <ViewPanel label="Ver borrador" icon={<Eye size={14} />} variant="ghost" size="large" title={draft.title} description={`Borrador guardado el ${formatDateTime(draft.updated_at)}`} testId={`legal-preview:${item.key}`}>
                <LegalSections sections={draft.sections} />
              </ViewPanel>
              {data.can_manage && (
                <>
                  <PanelAction<LandingEditState> label="Descartar" icon={<Trash2 size={14} />} variant="ghost" size="sm" formId={`legal-discard-${item.key}`} title="Descartar borrador" submitLabel="Descartar borrador" successToast="Borrador descartado." action={discardLegalDraft} initial={LANDING_EDIT_INITIAL} testId={`legal-discard:${item.key}`}>
                    {() => (
                      <>
                        <Target item={item} version={draft.lock_version} />
                        <p className="text-[13.5px] text-fg-2">Se pierde lo que escribiste en el borrador. La versión {current.version} sigue publicada.</p>
                      </>
                    )}
                  </PanelAction>
                  {!upcoming && (
                    <PanelAction<LandingEditState> label="Publicar" icon={<Send size={14} />} variant="primary" size="sm" formId={`legal-publish-${item.key}`} title={`Publicar ${item.label}`} submitLabel="Publicar versión" successToast="Versión publicada." action={publishLegal} initial={LANDING_EDIT_INITIAL} testId={`legal-publish:${item.key}`}>
                      {(state) => (
                        <>
                          <Target item={item} version={draft.lock_version} />
                          <LegalPublishFields item={item} today={data.today} noticeDays={data.notice_days} recipients={data.recipients} errors={state.errors} />
                        </>
                      )}
                    </PanelAction>
                  )}
                </>
              )}
            </>
          )}
          <Button href={legalHref(item.key)} target="_blank" size="sm" variant="ghost" icon={<ArrowUpRight size={15} />}>
            Ver página
          </Button>
        </div>
        <SimpleTable
          columns={COLUMNS}
          empty=""
          testId={`legal-versions:${item.key}`}
          rows={item.versions.map((row) => ({
            key: row.version,
            muted: row.status === "retirado",
            cells: [
              row.status === "retirado" ? (
                row.version
              ) : (
                <Link key="version" href={legalHref(item.key, row.version)} target="_blank" className="font-semibold text-accent hover:underline">
                  {row.version}
                </Link>
              ),
              versionState(item, row),
              formatDate(row.effective_on),
              versionNote(row),
              row.accepted,
            ],
          }))}
        />
      </Card>
    </li>
  );
}

export function LegalDocuments({ data }: { data: LegalOverview }) {
  return (
    <ul className="grid grid-cols-1 gap-5">
      {data.documents.map((item) => (
        <LegalCard key={item.key} item={item} data={data} />
      ))}
    </ul>
  );
}
