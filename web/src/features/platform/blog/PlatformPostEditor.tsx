"use client";

import { useProduct } from "@/components/shell/BrandMark";
import { CircleSlash, ExternalLink, FilePen, Send, Sparkles, Trash2 } from "lucide-react";
import { type ReactNode, useState } from "react";
import { changePlatformPostStatus, deletePlatformPost, savePlatformPost, uploadPlatformBlogImage } from "@/app/plataforma/(consola)/blog/actions";
import { ArticleForm, AsideCard } from "@/components/blog/ArticleForm";
import { Badge } from "@/components/ui/Badge";
import { Button } from "@/components/ui/Button";
import { ChipToggleGroup } from "@/components/ui/ChipToggleGroup";
import { InfoTip } from "@/components/ui/InfoTip";
import { RepeatableFields } from "@/components/ui/RepeatableFields";
import { SelectField } from "@/components/ui/SelectField";
import { SwitchField } from "@/components/ui/SwitchField";
import { TextField } from "@/components/ui/TextField";
import type { ConsolePost, PostsOverview } from "@/lib/landing-content";
import type { ArticleImageKit } from "@/lib/article";
import { withProduct } from "@/lib/brand";
import { BLOG_SITES, type BlogSiteKey, blogImageHref, editorHref } from "@/lib/platform-blog";
import type { Tone } from "@/lib/tone";
import { type BlogPost, cityLabel, type PostsOverview as ShowcasePostsOverview } from "@/lib/vitrina";
import { ConsoleAction } from "../ConsoleAction";
import { PreviewButton } from "./BlogLanguagesCard";

const imageKit = (site: BlogSiteKey): ArticleImageKit => ({ src: blogImageHref, upload: uploadPlatformBlogImage.bind(null, site) });

export const POST_STATUS: Record<string, { label: string; tone: Tone }> = {
  borrador: { label: "Borrador", tone: "warn" },
  en_revision: { label: "En revisión", tone: "t1" },
  publicado: { label: "Publicado", tone: "ok" },
  archivado: { label: "Archivado", tone: "mute" },
};

const SHOWCASE_NEXT: Record<string, { value: string; label: string }[]> = {
  borrador: [{ value: "publicado", label: "Publicar" }, { value: "archivado", label: "Archivar" }],
  en_revision: [{ value: "publicado", label: "Publicar" }, { value: "borrador", label: "Volver a borrador" }],
  publicado: [{ value: "borrador", label: "Despublicar" }, { value: "archivado", label: "Archivar" }],
  archivado: [{ value: "borrador", label: "Volver a borrador" }],
};

export const showcaseNext = (status: string) => SHOWCASE_NEXT[status] ?? [];

const NEXT_ICON: Record<string, ReactNode> = { publicado: <Sparkles size={15} />, archivado: <CircleSlash size={15} />, borrador: <FilePen size={15} />, en_revision: <Send size={15} /> };

export function nextDescription(status: string, minWords: number): string {
  if (status === "publicado") return `Se publica la última versión guardada. Necesita al menos ${minWords} palabras.`;
  if (status === "archivado") return "Deja de verse en el blog. Conserva sus lecturas y comentarios.";
  return "Sale del blog y vuelve a borrador para seguir editándolo.";
}

export function publishBlocker({ words, minWords, listings, minListings }: { words: number; minWords: number; listings?: number; minListings?: number }): string | null {
  const missing: string[] = [];
  if (words < minWords) missing.push(`tiene ${words} palabras guardadas y necesita al menos ${minWords}`);
  if (listings !== undefined && minListings !== undefined && listings < minListings) missing.push(`enlaza ${listings} tours y necesita al menos ${minListings}`);
  return missing.length > 0 ? `Todavía no se puede publicar: ${missing.join("; ")}. Guarda los cambios y vuelve a intentarlo.` : null;
}

export function StatusActions({ site, id, title, next, minWords, blocked = null, rowTone = false }: { site: BlogSiteKey; id: string; title: string; next: { value: string; label: string }[]; minWords: number; blocked?: string | null; rowTone?: boolean }) {
  return (
    <>
      {next.map((option) => (
        <ConsoleAction
          key={option.value}
          id={`post-${option.value}-${id}`}
          label={option.label}
          icon={NEXT_ICON[option.value]}
          rowTone={rowTone ? "neutral" : undefined}
          variant={option.value === "publicado" ? "secondary" : "ghost"}
          title={`${option.label}: ${title}`}
          description={nextDescription(option.value, minWords)}
          submitLabel={option.label}
          action={changePlatformPostStatus}
          fields={{ site, id, status: option.value }}
          blocked={option.value === "publicado" ? blocked : null}
        />
      ))}
    </>
  );
}

export function DeleteAction({ site, id, title, deletable, rowTone = false }: { site: BlogSiteKey; id: string; title: string; deletable: boolean; rowTone?: boolean }) {
  if (!deletable) return null;
  return <ConsoleAction id={`post-eliminar-${id}`} label="Eliminar" icon={<Trash2 size={15} />} rowTone={rowTone ? "delete" : undefined} variant="ghost" title="Eliminar borrador" description={`${title}. Solo se elimina un borrador que nunca se publicó.`} submitLabel="Eliminar" action={deletePlatformPost} fields={{ site, id }} />;
}

function Header({ site, id, status, href }: { site: BlogSiteKey; id: string; status: string; href: string | null }) {
  const meta = POST_STATUS[status] ?? POST_STATUS.borrador;
  const product = useProduct();
  return (
    <>
      <Badge tone={meta.tone}>{meta.label}</Badge>
      <PreviewButton site={site} id={id} />
      {href && status === "publicado" && (
        <Button href={href} target="_blank" variant="ghost" size="sm" icon={<ExternalLink size={14} />}>
          Ver en {withProduct(BLOG_SITES[site].label, product)}
        </Button>
      )}
    </>
  );
}

export function KipuPostEditor({ overview, post }: { overview: PostsOverview; post?: ConsolePost }) {
  const product = useProduct();
  const [category, setCategory] = useState(post?.category ?? overview.categories[0]?.value ?? "");
  const [featured, setFeatured] = useState(post?.featured ?? false);
  const [comments, setComments] = useState(post?.allow_comments ?? true);
  const minWords = overview.rules.min_words;

  return (
    <ArticleForm
      formId={post ? `post-${post.id}` : "post-nuevo"}
      action={savePlatformPost}
      hidden={{ site: "kipucontrol", ...(post ? { id: post.id } : {}) }}
      images={imageKit("kipucontrol")}
      cover={{ id: post?.cover_image_id, alt: post?.cover_alt }}
      title={post?.title}
      titleLimits={{ min: 10, max: 200 }}
      summary={{ name: "excerpt", label: "Resumen", required: true, minLength: 30, maxLength: 320, value: post?.excerpt, hint: "Se ve en la lista del blog y en los buscadores." }}
      body={post?.body}
      minWords={minWords}
      updatedAt={post?.updated_at}
      publishedAt={post?.published_at}
      createdHref={(id) => editorHref("kipucontrol", id)}
      actions={
        post && (
          <>
            <Header site="kipucontrol" id={post.id} status={post.status} href={post.href} />
            <StatusActions site="kipucontrol" id={post.id} title={post.title} next={post.next} minWords={minWords} blocked={publishBlocker({ words: post.word_count, minWords })} />
            <DeleteAction site="kipucontrol" id={post.id} title={post.title} deletable={post.deletable} />
          </>
        )
      }
      aside={(markDirty) => (
        <>
          <AsideCard title="Datos" info={<InfoTip>Para publicar hace falta la categoría y al menos {minWords} palabras. Cada categoría tiene su propia página en el blog.</InfoTip>}>
            <SelectField
              label="Categoría"
              name="category"
              options={overview.categories}
              value={category}
              onChange={(value) => {
                setCategory(value);
                markDirty();
              }}
            />
            <TextField label="Palabra clave" name="focus_keyword" required minLength={3} maxLength={120} defaultValue={post?.focus_keyword} hint="Obligatoria. La frase con la que quieres aparecer en los buscadores." />
            <TextField label="Complemento del título" name="title_accent" maxLength={120} defaultValue={post?.title_accent ?? ""} hint="Opcional. Se muestra en color." />
            <TextField label="Dirección" name="slug" maxLength={150} defaultValue={post?.slug ?? ""} hint="Se arma del título si la dejas vacía." />
          </AsideCard>
          <AsideCard title="Autor">
            <TextField label="Nombre" name="author_name" maxLength={80} defaultValue={post?.author_name ?? ""} placeholder={`Equipo ${product.name}`} />
            <TextField label="Cargo" name="author_role" maxLength={120} defaultValue={post?.author_role ?? ""} />
          </AsideCard>
          <AsideCard title="Opciones">
            <SwitchField
              label="Destacar en el blog"
              name="featured"
              checked={featured}
              onCheckedChange={(value) => {
                setFeatured(value);
                markDirty();
              }}
              hint="Solo un artículo se destaca a la vez."
            />
            <SwitchField
              label="Recibir comentarios"
              name="allow_comments"
              checked={comments}
              onCheckedChange={(value) => {
                setComments(value);
                markDirty();
              }}
            />
          </AsideCard>
          <AsideCard title="Preguntas frecuentes">
            <RepeatableFields label="Preguntas" name="faq" fields={[{ key: "q", label: "Pregunta", maxLength: 200 }, { key: "a", label: "Respuesta", multiline: true, maxLength: 800 }]} defaultValue={(post?.faq ?? []).map((item) => ({ q: item.q, a: item.a }))} addLabel="Agregar pregunta" itemLabel="Pregunta" max={10} />
          </AsideCard>
        </>
      )}
    />
  );
}

export function ShowcasePostEditor({ overview, post, publicHref }: { overview: ShowcasePostsOverview; post?: BlogPost; publicHref: string | null }) {
  const cities = Array.from(new Set(overview.listings.map((listing) => listing.city)));
  const [city, setCity] = useState(post?.city ?? "");
  const minWords = overview.rules.min_words;

  return (
    <ArticleForm
      formId={post ? `post-${post.id}` : "post-nuevo"}
      action={savePlatformPost}
      hidden={{ site: "rutas-libres", ...(post ? { id: post.id } : {}) }}
      images={imageKit("rutas-libres")}
      cover={{ id: post?.cover_image_id, alt: post?.cover_alt }}
      title={post?.title}
      titleLimits={{ min: 10, max: 200 }}
      summary={{ name: "excerpt", label: "Resumen", required: true, minLength: 20, maxLength: 320, value: post?.excerpt, hint: "Se ve en la lista del blog y en los buscadores." }}
      body={post?.body}
      minWords={minWords}
      updatedAt={post?.updated_at}
      publishedAt={post?.published_at}
      createdHref={(id) => editorHref("rutas-libres", id)}
      actions={
        post && (
          <>
            <Header site="rutas-libres" id={post.id} status={post.status} href={publicHref} />
            <StatusActions site="rutas-libres" id={post.id} title={post.title} next={showcaseNext(post.status)} minWords={minWords} blocked={publishBlocker({ words: post.word_count, minWords, listings: post.linked_listing_ids.length, minListings: overview.rules.min_listings })} />
          </>
        )
      }
      aside={(markDirty) => (
        <>
          <AsideCard title="Datos" info={<InfoTip>Para publicar: {minWords} palabras o más, palabra clave y {overview.rules.min_listings} tours publicados de la ciudad del artículo.</InfoTip>}>
            <SelectField
              label="Ciudad"
              name="city"
              options={[{ value: "", label: "Todo el Perú" }, ...cities.map((value) => ({ value, label: cityLabel(value) }))]}
              value={city}
              onChange={(value) => {
                setCity(value);
                markDirty();
              }}
            />
            <TextField label="Palabra clave" name="focus_keyword" required minLength={3} maxLength={120} defaultValue={post?.focus_keyword} hint="Obligatoria. La frase con la que quieres aparecer en los buscadores." />
            <TextField label="Dirección" name="slug" maxLength={160} defaultValue={post?.slug ?? ""} hint="Se arma del título si la dejas vacía." />
          </AsideCard>
          <AsideCard title="Tours enlazados">
            <div onClickCapture={markDirty}>
              <ChipToggleGroup label="Tours de la vitrina" name="linked_listings" options={overview.listings.filter((listing) => !city || listing.city === city).map((listing) => ({ value: listing.id, label: listing.title }))} defaultValue={post?.linked_listing_ids ?? []} hint={`Elige al menos ${overview.rules.min_listings}. Se muestran al final del artículo.`} />
            </div>
          </AsideCard>
        </>
      )}
    />
  );
}
