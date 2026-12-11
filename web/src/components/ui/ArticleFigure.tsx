import Image from "next/image";
import { cn } from "@/lib/cn";

interface ArticleFigureProps {
  src: string;
  alt: string;
  priority?: boolean;
  ratio?: "free" | "cover";
  className?: string;
}

export function ArticleFigure({ src, alt, priority = false, ratio = "free", className }: ArticleFigureProps) {
  return (
    <figure className={cn("overflow-hidden rounded-tile border border-line bg-surface-2", className)}>
      <Image
        src={src}
        alt={alt}
        width={1600}
        height={900}
        unoptimized
        priority={priority}
        sizes="(max-width: 860px) 100vw, 860px"
        className={cn("block w-full", ratio === "cover" ? "aspect-[16/9] object-cover" : "h-auto")}
      />
    </figure>
  );
}
