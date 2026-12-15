export interface ScheduleWarning {
  key: string;
  type: "cruce" | "antes_de_llegada" | "despues_del_vuelo" | string;
  date: string;
  first: string;
  second: string;
  time: string;
  text: string;
  acknowledged?: boolean;
}

export interface ScheduleState {
  items: ScheduleWarning[];
  pending: number;
  code?: string;
  arrival_time?: string | null;
  departure_time?: string | null;
}
