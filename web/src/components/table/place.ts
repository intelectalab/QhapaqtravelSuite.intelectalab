"use client";

import { createContext } from "react";

export type ActionPlace = "icon" | "main" | "menu";

export const ActionPlaceContext = createContext<ActionPlace>("icon");
