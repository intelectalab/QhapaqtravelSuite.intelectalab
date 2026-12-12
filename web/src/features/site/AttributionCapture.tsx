"use client";

import { useEffect, useState } from "react";
import { captureAttribution, currentAttribution } from "@/lib/attribution";

export function AttributionCapture() {
  useEffect(() => {
    captureAttribution();
  }, []);
  return null;
}

export function AttributionField() {
  const [value, setValue] = useState("");
  useEffect(() => {
    const pair = currentAttribution();
    const id = setTimeout(() => setValue(pair ? JSON.stringify(pair) : ""), 0);
    return () => clearTimeout(id);
  }, []);
  return <input type="hidden" name="attribution" value={value} />;
}
