/**
 * Types des réponses de l'API Laravel (API Resources).
 * Les quantités et montants arrivent sous forme de chaînes décimales exactes
 * ("1250.500") : elles sont formatées à l'affichage, jamais recalculées ici.
 */

export type Role = 'admin' | 'manager' | 'technician';

export interface Labelled<T extends string = string> {
  value: T;
  label: string;
}

export interface User {
  id: number;
  name: string;
  email: string;
  phone: string | null;
  role: Labelled<Role>;
  is_active: boolean;
  farm: { id: number; name: string } | null;
}

export interface LoginResponse {
  token: string;
  token_type: 'Bearer';
  expires_at: string;
  user: User;
}

export interface Paginated<T> {
  data: T[];
  meta: { current_page: number; last_page: number; total: number; per_page: number };
}

export interface AppNotification {
  id: string;
  type: 'stock_critical' | 'ledger_tampered' | string;
  data: { message: string; [key: string]: unknown };
  read_at: string | null;
  created_at: string;
}

export interface NotificationList {
  data: AppNotification[];
  meta: { unread_count: number; current_page: number; last_page: number; total: number };
}

export type ForecastStatus = 'ok' | 'order_soon' | 'order_now' | 'no_consumption';

export interface Dashboard {
  generated_at: string;
  batches: { active: number; planned: number; animals: number };
  production_units: { total: number; operational: number; capacity: number };
  stocks: {
    value: string;
    items: {
      id: number;
      name: string;
      category: string;
      unit: string;
      quantity_available: string;
      alert_threshold: string;
      is_critical: boolean;
    }[];
  };
  alerts: {
    critical_stocks: { input_id: number; name: string; quantity: string; unit: string }[];
    orders_to_place: {
      input_id: number;
      name: string;
      status: ForecastStatus;
      order_deadline_on: string;
      suggested_order_quantity: string;
      unit: string;
    }[];
  };
  next_stockout: { input: string; stockout_on: string; days_remaining: string } | null;
  recent_activities: {
    id: number;
    type: string;
    performed_at: string;
    batch: string;
    user: string;
    description: string | null;
  }[];
  indicators: {
    occupancy_rate: string | null;
    mortality_rate_active_batches: string | null;
    ration_compliance_7d: string | null;
    avg_feed_conversion_ratio: string | null;
  };
  finance?: {
    month_to_date: { expenses: string; revenues: string; margin: string };
    year_to_date: { expenses: string; revenues: string; margin: string; margin_rate: string | null };
    monthly: { month: string; expenses: string; revenues: string; margin: string }[];
  };
  unread_notifications: number;
}
