import "server-only";
import { cache } from "react";
import type { ExtractionsOverview, PlatformBackupsOverview, RestoreTestsOverview } from "@/lib/platformBackups";
import { platformGet } from "./platform";

export const getPlatformBackups = cache(() => platformGet<PlatformBackupsOverview>("/backups"));

export const getPlatformExtractions = () => platformGet<ExtractionsOverview>("/backups/extractions");

export const getRestoreTests = () => platformGet<RestoreTestsOverview>("/backups/restore-tests");
