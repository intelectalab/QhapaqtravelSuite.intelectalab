export type BlogSiteKey = "kipucontrol" | "rutas-libres";

export interface BlogSiteConfig {
  key: BlogSiteKey;
  label: string;
  api: string;
  publicBase: string;
  list: string;
  imageSite: "kipucontrol" | "rutaslibres";
}

export const BLOG_SITES: Record<BlogSiteKey, BlogSiteConfig> = {
  kipucontrol: { key: "kipucontrol", label: "KipuControl", api: "/landing/posts", publicBase: "/software/blog", list: "/plataforma/blog", imageSite: "kipucontrol" },
  "rutas-libres": { key: "rutas-libres", label: "Rutas Libres", api: "/showcase/posts", publicBase: "/vitrina/blog", list: "/plataforma/blog/rutas-libres", imageSite: "rutaslibres" },
};

export const blogImageHref = (id: string) => `/software/blog/imagen/${encodeURIComponent(id)}`;

export const editorHref = (site: BlogSiteKey, id?: string) => `/plataforma/blog/${site}/${id ? encodeURIComponent(id) : "nuevo"}`;

export interface EditorResult {
  message: string | null;
  done: boolean;
  notice?: string | null;
  id?: string;
}

export const EDITOR_INITIAL: EditorResult = { message: null, done: false };
