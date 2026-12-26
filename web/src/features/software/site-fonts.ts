import localFont from "next/font/local";

const text = localFont({ src: "./fonts/instrument-sans.woff2", variable: "--font-landing-text", weight: "400 700", display: "swap" });

export const landingFonts = text.variable;
