"use client";

import * as Popover from "@radix-ui/react-popover";
import * as Tooltip from "@radix-ui/react-tooltip";
import Image from "@tiptap/extension-image";
import { Placeholder } from "@tiptap/extensions";
import { type Editor, EditorContent, useEditor, useEditorState } from "@tiptap/react";
import StarterKit from "@tiptap/starter-kit";
import { Bold, Heading2, Heading3, ImagePlus, Italic, Link2, List, ListOrdered, Minus, Quote, Redo2, Trash2, Undo2, Unlink } from "lucide-react";
import { type ReactNode, useId, useMemo, useState } from "react";
import { useImageUpload } from "@/components/blog/useImageUpload";
import { type ArticleImageKit, countWords, readingMinutes, safeHref } from "@/lib/article";
import { docToMarkdown, markdownToDoc } from "@/lib/article-editor";
import { cn } from "@/lib/cn";
import { formatNumber } from "@/lib/format";
import { Button } from "./Button";
import { FieldError } from "./FieldError";
import { BUBBLE } from "./InfoTip";

interface ArticleEditorProps {
  name: string;
  label: string;
  defaultValue?: string | null;
  placeholder?: string;
  minWords?: number;
  hint?: ReactNode;
  error?: string | null;
  images?: ArticleImageKit;
  onChange?: (markdown: string) => void;
}

interface ToolProps {
  label: string;
  shortcut?: string;
  icon: ReactNode;
  active?: boolean;
  disabled?: boolean;
  onClick: () => void;
}

function Tool({ label, shortcut, icon, active = false, disabled = false, onClick }: ToolProps) {
  return (
    <Tooltip.Root>
      <Tooltip.Trigger asChild>
        <button
          type="button"
          aria-label={label}
          aria-pressed={active}
          disabled={disabled}
          onMouseDown={(event) => event.preventDefault()}
          onClick={onClick}
          className={cn("grid h-8 w-8 place-items-center rounded-[9px] text-fg-2 transition hover:bg-surface-2 hover:text-fg disabled:pointer-events-none disabled:opacity-35", active && "bg-[color-mix(in_srgb,var(--accent)_14%,transparent)] text-accent hover:bg-[color-mix(in_srgb,var(--accent)_20%,transparent)] hover:text-accent")}
        >
          {icon}
        </button>
      </Tooltip.Trigger>
      <Tooltip.Portal>
        <Tooltip.Content sideOffset={6} className="z-50 rounded-[9px] bg-fg px-2.5 py-1.5 text-[12px] font-medium text-surface shadow-lg">
          {label}
          {shortcut && <span className="ml-2 font-mono text-[11px] opacity-60">{shortcut}</span>}
        </Tooltip.Content>
      </Tooltip.Portal>
    </Tooltip.Root>
  );
}

const Divider = () => <span aria-hidden className="mx-1 h-5 w-px bg-line" />;

function LinkTool({ editor, active }: { editor: Editor; active: boolean }) {
  const [open, setOpen] = useState(false);
  const [href, setHref] = useState("");
  const [invalid, setInvalid] = useState(false);
  const id = useId();

  const show = (next: boolean) => {
    if (next) {
      setHref(String(editor.getAttributes("link").href ?? ""));
      setInvalid(false);
    }
    setOpen(next);
  };

  const apply = () => {
    const value = href.trim();
    const target = safeHref(value) ?? safeHref(/^[\w-]+(\.[\w-]+)+/.test(value) ? `https://${value}` : undefined);
    if (!target) {
      setInvalid(true);
      return;
    }
    editor.chain().focus().extendMarkRange("link").setLink({ href: target }).run();
    setOpen(false);
  };

  return (
    <Popover.Root open={open} onOpenChange={show}>
      <Tooltip.Root>
        <Tooltip.Trigger asChild>
          <Popover.Trigger asChild>
            <button type="button" aria-label="Enlace" aria-pressed={active} onMouseDown={(event) => event.preventDefault()} className={cn("grid h-8 w-8 place-items-center rounded-[9px] text-fg-2 transition hover:bg-surface-2 hover:text-fg", active && "bg-[color-mix(in_srgb,var(--accent)_14%,transparent)] text-accent")}>
              <Link2 size={16} />
            </button>
          </Popover.Trigger>
        </Tooltip.Trigger>
        <Tooltip.Portal>
          <Tooltip.Content sideOffset={6} className="z-50 rounded-[9px] bg-fg px-2.5 py-1.5 text-[12px] font-medium text-surface shadow-lg">
            Enlace
          </Tooltip.Content>
        </Tooltip.Portal>
      </Tooltip.Root>
      <Popover.Portal>
        <Popover.Content sideOffset={8} align="start" collisionPadding={12} className={cn(BUBBLE, "w-[320px] max-w-[calc(100vw-24px)]")}>
          <form
            onSubmit={(event) => {
              event.preventDefault();
              event.stopPropagation();
              apply();
            }}
            className="flex flex-col gap-2.5"
          >
            <label htmlFor={id} className="text-[13px] font-semibold text-fg">Dirección del enlace</label>
            <input
              id={id}
              autoFocus
              value={href}
              onChange={(event) => {
                setHref(event.target.value);
                setInvalid(false);
              }}
              placeholder="https://… o /blog/otro-articulo"
              className={cn("h-10 w-full rounded-control border bg-surface px-3 text-[14px] text-fg outline-none transition placeholder:text-fg-3 focus:border-accent", invalid ? "border-bad" : "border-line")}
            />
            {invalid && <p className="text-[12.5px] text-bad">Usa una dirección que empiece con https://, / o mailto:.</p>}
            <div className="flex justify-end gap-2">
              {active && (
                <Button
                  type="button"
                  size="sm"
                  variant="ghost"
                  icon={<Unlink size={14} />}
                  onClick={() => {
                    editor.chain().focus().extendMarkRange("link").unsetLink().run();
                    setOpen(false);
                  }}
                >
                  Quitar
                </Button>
              )}
              <Button type="submit" size="sm" variant="primary">Aplicar</Button>
            </div>
          </form>
        </Popover.Content>
      </Popover.Portal>
    </Popover.Root>
  );
}

const ArticleImage = Image.extend({
  addAttributes() {
    return {
      ...this.parent?.(),
      imageId: {
        default: null,
        parseHTML: (element) => element.getAttribute("data-image-id"),
        renderHTML: (attributes) => (attributes.imageId ? { "data-image-id": attributes.imageId } : {}),
      },
    };
  },
});

function ImageTool({ editor, images, active }: { editor: Editor; images: ArticleImageKit; active: boolean }) {
  const [open, setOpen] = useState(false);
  const [alt, setAlt] = useState("");
  const [pendingId, setPendingId] = useState<string | null>(null);
  const { input, uploading, error, setError, upload, accept } = useImageUpload(images);
  const id = useId();

  const show = (next: boolean) => {
    if (next) {
      setAlt(active ? String(editor.getAttributes("image").alt ?? "") : "");
      setPendingId(null);
      setError(null);
    }
    setOpen(next);
  };

  const apply = () => {
    const text = alt.trim();
    if (active) {
      editor.chain().focus().updateAttributes("image", { alt: text }).run();
    } else if (pendingId) {
      editor.chain().focus().insertContent({ type: "image", attrs: { src: images.src(pendingId), alt: text, imageId: pendingId } }).run();
    }
    setOpen(false);
  };

  return (
    <Popover.Root open={open} onOpenChange={show}>
      <Tooltip.Root>
        <Tooltip.Trigger asChild>
          <Popover.Trigger asChild>
            <button type="button" aria-label="Imagen" aria-pressed={active} onMouseDown={(event) => event.preventDefault()} className={cn("grid h-8 w-8 place-items-center rounded-[9px] text-fg-2 transition hover:bg-surface-2 hover:text-fg", active && "bg-[color-mix(in_srgb,var(--accent)_14%,transparent)] text-accent")}>
              <ImagePlus size={16} />
            </button>
          </Popover.Trigger>
        </Tooltip.Trigger>
        <Tooltip.Portal>
          <Tooltip.Content sideOffset={6} className="z-50 rounded-[9px] bg-fg px-2.5 py-1.5 text-[12px] font-medium text-surface shadow-lg">
            Imagen
          </Tooltip.Content>
        </Tooltip.Portal>
      </Tooltip.Root>
      <Popover.Portal>
        <Popover.Content sideOffset={8} align="start" collisionPadding={12} className={cn(BUBBLE, "w-[340px] max-w-[calc(100vw-24px)]")}>
          <form
            onSubmit={(event) => {
              event.preventDefault();
              event.stopPropagation();
              apply();
            }}
            className="flex flex-col gap-2.5"
          >
            <p className="text-[13px] font-semibold text-fg">{active ? "Imagen del artículo" : "Agregar una imagen"}</p>
            <input
              ref={input}
              type="file"
              accept={accept}
              hidden
              data-testid="article-image-file"
              onChange={async (event) => {
                const file = event.target.files?.[0];
                event.target.value = "";
                if (!file) return;
                const next = await upload(file);
                if (next) setPendingId(next);
              }}
            />
            {!active &&
              (pendingId ? (
                <div role="img" aria-label="Imagen subida" className="aspect-[16/9] w-full rounded-control border border-line bg-surface-2 bg-cover bg-center" style={{ backgroundImage: `url(${images.src(pendingId)})` }} />
              ) : (
                <button
                  type="button"
                  disabled={uploading}
                  onClick={() => input.current?.click()}
                  className="flex h-24 w-full flex-col items-center justify-center gap-1.5 rounded-control border border-dashed border-line bg-surface-2/50 text-[13px] text-fg-3 transition hover:border-accent hover:text-accent disabled:opacity-60"
                >
                  <ImagePlus size={20} />
                  {uploading ? "Subiendo…" : "Elegir imagen (JPG, PNG o WebP, hasta 5 MB)"}
                </button>
              ))}
            {error && <p role="alert" className="text-[12.5px] text-bad">{error}</p>}
            <label htmlFor={id} className="text-[12.5px] font-semibold text-fg">Describe la imagen</label>
            <input
              id={id}
              value={alt}
              maxLength={200}
              onChange={(event) => setAlt(event.target.value)}
              placeholder="Ej.: Balcones coloniales en la Plaza Mayor de Lima"
              className="h-10 w-full rounded-control border border-line bg-surface px-3 text-[14px] text-fg outline-none transition placeholder:text-fg-3 focus:border-accent"
            />
            <div className="flex justify-end gap-2">
              {active && (
                <Button
                  type="button"
                  size="sm"
                  variant="ghost"
                  icon={<Trash2 size={14} />}
                  onClick={() => {
                    editor.chain().focus().deleteSelection().run();
                    setOpen(false);
                  }}
                >
                  Quitar
                </Button>
              )}
              <Button type="submit" size="sm" variant="primary" disabled={!active && !pendingId}>
                {active ? "Guardar" : "Insertar"}
              </Button>
            </div>
          </form>
        </Popover.Content>
      </Popover.Portal>
    </Popover.Root>
  );
}

function Toolbar({ editor, images }: { editor: Editor; images?: ArticleImageKit }) {
  const state = useEditorState({
    editor,
    selector: ({ editor: current }) => ({
      bold: current.isActive("bold"),
      italic: current.isActive("italic"),
      h2: current.isActive("heading", { level: 2 }),
      h3: current.isActive("heading", { level: 3 }),
      bullet: current.isActive("bulletList"),
      ordered: current.isActive("orderedList"),
      quote: current.isActive("blockquote"),
      link: current.isActive("link"),
      image: current.isActive("image"),
      undo: current.can().undo(),
      redo: current.can().redo(),
    }),
  });
  const run = (command: (chain: ReturnType<Editor["chain"]>) => ReturnType<Editor["chain"]>) => () => command(editor.chain().focus()).run();

  return (
    <Tooltip.Provider delayDuration={250}>
      <div role="toolbar" aria-label="Formato del artículo" className="sticky top-[var(--topbar-h,64px)] z-10 flex flex-wrap items-center gap-0.5 border-b border-line bg-surface/95 px-2 py-1.5 backdrop-blur">
        <Tool label="Negrita" shortcut="Ctrl B" icon={<Bold size={16} />} active={state.bold} onClick={run((chain) => chain.toggleBold())} />
        <Tool label="Cursiva" shortcut="Ctrl I" icon={<Italic size={16} />} active={state.italic} onClick={run((chain) => chain.toggleItalic())} />
        <Divider />
        <Tool label="Subtítulo de sección" icon={<Heading2 size={16} />} active={state.h2} onClick={run((chain) => chain.toggleHeading({ level: 2 }))} />
        <Tool label="Subtítulo menor" icon={<Heading3 size={16} />} active={state.h3} onClick={run((chain) => chain.toggleHeading({ level: 3 }))} />
        <Divider />
        <Tool label="Lista con viñetas" icon={<List size={16} />} active={state.bullet} onClick={run((chain) => chain.toggleBulletList())} />
        <Tool label="Lista numerada" icon={<ListOrdered size={16} />} active={state.ordered} onClick={run((chain) => chain.toggleOrderedList())} />
        <Tool label="Cita o consejo" icon={<Quote size={16} />} active={state.quote} onClick={run((chain) => chain.toggleBlockquote())} />
        <Divider />
        <LinkTool editor={editor} active={state.link} />
        {images && <ImageTool editor={editor} images={images} active={state.image} />}
        <Tool label="Separador" icon={<Minus size={16} />} onClick={run((chain) => chain.setHorizontalRule())} />
        <Divider />
        <Tool label="Deshacer" shortcut="Ctrl Z" icon={<Undo2 size={16} />} disabled={!state.undo} onClick={run((chain) => chain.undo())} />
        <Tool label="Rehacer" shortcut="Ctrl Y" icon={<Redo2 size={16} />} disabled={!state.redo} onClick={run((chain) => chain.redo())} />
      </div>
    </Tooltip.Provider>
  );
}

const CONTENT = cn(
  "min-h-[420px] px-6 py-5 text-[15.5px] leading-[1.75] text-fg-2 outline-none",
  "[&_h2]:mb-2 [&_h2]:mt-7 [&_h2]:text-[22px] [&_h2]:font-bold [&_h2]:leading-tight [&_h2]:tracking-tight [&_h2]:text-fg [&_h2:first-child]:mt-0",
  "[&_h3]:mb-1.5 [&_h3]:mt-5 [&_h3]:text-[17.5px] [&_h3]:font-semibold [&_h3]:text-fg",
  "[&_p]:my-2.5 [&_strong]:font-semibold [&_strong]:text-fg",
  "[&_ul]:my-3 [&_ul]:list-disc [&_ul]:pl-6 [&_ol]:my-3 [&_ol]:list-decimal [&_ol]:pl-6 [&_li]:my-1 [&_li]:pl-1 [&_li>p]:my-0 [&_li::marker]:text-accent",
  "[&_blockquote]:my-4 [&_blockquote]:border-l-[3px] [&_blockquote]:border-accent [&_blockquote]:bg-surface-2/60 [&_blockquote]:py-1 [&_blockquote]:pl-4 [&_blockquote]:italic [&_blockquote]:text-fg",
  "[&_a]:font-medium [&_a]:text-accent [&_a]:underline [&_a]:underline-offset-[3px]",
  "[&_hr]:my-6 [&_hr]:border-line [&_hr.ProseMirror-selectednode]:border-accent",
  "[&_img]:my-5 [&_img]:block [&_img]:h-auto [&_img]:max-w-full [&_img]:rounded-control [&_img.ProseMirror-selectednode]:outline [&_img.ProseMirror-selectednode]:outline-2 [&_img.ProseMirror-selectednode]:outline-offset-2 [&_img.ProseMirror-selectednode]:outline-accent",
  "[&_p.is-editor-empty:first-child]:before:pointer-events-none [&_p.is-editor-empty:first-child]:before:float-left [&_p.is-editor-empty:first-child]:before:h-0 [&_p.is-editor-empty:first-child]:before:text-fg-3 [&_p.is-editor-empty:first-child]:before:content-[attr(data-placeholder)]",
);

export function ArticleEditor({ name, label, defaultValue, placeholder = "Escribe el artículo. Usa la barra para dar formato.", minWords, hint, error, images, onChange }: ArticleEditorProps) {
  const labelId = useId();
  const imageSrc = images?.src;
  const initial = useMemo(() => markdownToDoc(defaultValue ?? "", imageSrc), [defaultValue, imageSrc]);
  const [markdown, setMarkdown] = useState(() => docToMarkdown(initial));
  const editor = useEditor({
    immediatelyRender: false,
    extensions: [
      StarterKit.configure({
        heading: { levels: [2, 3] },
        code: false,
        codeBlock: false,
        strike: false,
        underline: false,
        link: { openOnClick: false, autolink: true, defaultProtocol: "https", HTMLAttributes: { rel: "noopener noreferrer", target: null } },
      }),
      Placeholder.configure({ placeholder }),
      ArticleImage.configure({ inline: false, allowBase64: false }),
    ],
    content: initial,
    editorProps: { attributes: { "aria-labelledby": labelId, "aria-multiline": "true", role: "textbox", class: CONTENT, "data-testid": `field:${name}` } },
    onUpdate: ({ editor: current }) => {
      const next = docToMarkdown(current.getJSON());
      setMarkdown(next);
      onChange?.(next);
    },
  });
  const words = countWords(markdown);
  const short = minWords !== undefined && words < minWords;

  return (
    <div>
      <span id={labelId} className="mb-1.5 block text-[13px] font-semibold text-fg">{label}</span>
      <div className={cn("overflow-clip rounded-card border bg-surface transition focus-within:border-accent focus-within:shadow-[0_0_0_3px_color-mix(in_srgb,var(--accent)_12%,transparent)]", error ? "border-bad" : "border-line")}>
        {editor ? <Toolbar editor={editor} images={images} /> : <div className="h-[45px] border-b border-line" />}
        <EditorContent editor={editor} />
        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-line bg-surface-2/50 px-4 py-2.5 text-[12.5px] text-fg-3">
          <span>
            <b className={cn("font-mono font-semibold", short ? "text-warn" : "text-fg")}>{formatNumber(words)}</b> palabras · {readingMinutes(markdown)} min de lectura
          </span>
          {minWords !== undefined && (
            <span className="flex items-center gap-2">
              <span className="h-1.5 w-28 overflow-hidden rounded-full bg-line">
                <span className={cn("block h-full rounded-full transition-[width] duration-500", short ? "bg-warn" : "bg-ok")} style={{ width: `${Math.min(100, Math.round((words / minWords) * 100))}%` }} />
              </span>
              {short ? `Faltan ${formatNumber(minWords - words)} para publicar` : "Listo para publicar"}
            </span>
          )}
        </div>
      </div>
      <input type="hidden" name={name} value={markdown} />
      <FieldError name={name} message={error} />
      {hint && !error && <div className="mt-1.5 text-[12.5px] text-fg-3">{hint}</div>}
    </div>
  );
}
