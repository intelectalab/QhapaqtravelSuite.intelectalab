const luminance = (hex: string) => {
  const channels = [1, 3, 5].map((index) => {
    const value = parseInt(hex.slice(index, index + 2), 16) / 255;
    return value <= 0.03928 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
  });
  return 0.2126 * channels[0] + 0.7152 * channels[1] + 0.0722 * channels[2];
};

export function textOn(hex: string): string {
  return luminance(hex) > 0.3 ? "#141a33" : "#ffffff";
}

export function readableOnWhite(hex: string): boolean {
  return 1.05 / (luminance(hex) + 0.05) >= 4.5;
}

export function inkFor(brand: string, fallback: string): string {
  return readableOnWhite(brand) ? brand : fallback;
}
