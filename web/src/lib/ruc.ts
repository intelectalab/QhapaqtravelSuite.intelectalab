const WEIGHTS = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];

export function rucCheckDigit(firstTen: string): number {
  const sum = WEIGHTS.reduce((total, weight, index) => total + Number(firstTen[index]) * weight, 0);
  return (11 - (sum % 11)) % 10;
}

export function isValidRuc(ruc: string): boolean {
  return /^(10|15|17|20)\d{9}$/.test(ruc) && rucCheckDigit(ruc.slice(0, 10)) === Number(ruc[10]);
}
