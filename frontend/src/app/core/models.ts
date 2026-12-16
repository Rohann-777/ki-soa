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
    year_to_date: {
      expenses: string;
      revenues: string;
      margin: string;
      margin_rate: string | null;
    };
    monthly: { month: string; expenses: string; revenues: string; margin: string }[];
  };
  unread_notifications: number;
}

// --- Référentiels ------------------------------------------------------------

export interface Option {
  value: string;
  label: string;
}

export interface Options {
  farm_types: Option[];
  farm_statuses: Option[];
  user_roles: Option[];
  building_types: Option[];
  building_states: Option[];
  batch_statuses: Option[];
  batch_output_types: Option[];
  activity_types: Option[];
  input_categories: Option[];
  stock_movement_types: Option[];
  expense_categories: Option[];
  revenue_categories: Option[];
  forecast_methods: Option[];
}

export interface Production {
  id: number;
  name: string;
  unit: string;
  description: string | null;
  batches_count?: number;
}

export interface Building {
  id: number;
  code: string;
  name: string;
  type: Labelled;
  capacity: number;
  location: string | null;
  state: Labelled;
  commissioned_on: string | null;
  active_batches_count?: number;
  can: { update: boolean; delete: boolean };
}

export interface StaffMember {
  id: number;
  name: string;
  role: Labelled<Role>;
}

// --- Lots (campagnes) --------------------------------------------------------

export type BatchStatus = 'planned' | 'active' | 'completed' | 'cancelled';

export interface Batch {
  id: number;
  code: string;
  status: Labelled<BatchStatus>;
  building: { id: number; code: string; name: string };
  production: { id: number; name: string; unit: string };
  started_on: string;
  expected_end_on: string;
  ended_on: string | null;
  duration_days: number;
  initial_headcount: number;
  current_headcount: number;
  initial_avg_weight_kg: string | null;
  notes: string | null;
  can: { update: boolean; change_status: boolean };
}

export interface Ration {
  id: number;
  batch_id: number;
  input: { id: number; name: string };
  kg_per_head_per_day: string;
  starts_on: string;
  ends_on: string | null;
  in_effect: boolean;
  daily_need_kg: string;
}

export interface BatchOutput {
  id: number;
  batch_id: number;
  type: Labelled<'sale' | 'mortality' | 'culling'>;
  head_count: number;
  total_weight_kg: string | null;
  avg_weight_kg: string | null;
  occurred_on: string;
  notes: string | null;
  user: { id: number; name: string };
  revenue: { id: number; amount: string } | null;
}

export interface BatchPerformance {
  batch: {
    id: number;
    code: string;
    status: string;
    building: string;
    production: string;
    started_on: string;
    ended_on: string | null;
    duration_days: number;
  };
  technical: {
    initial_headcount: number;
    current_headcount: number;
    mortality_heads: number;
    mortality_rate: string | null;
    sold_heads: number;
    sold_weight_kg: string;
    avg_sale_weight_kg: string | null;
    feed_kg: string;
    feed_per_head_kg: string | null;
    feed_conversion_ratio: string | null;
  };
  economics: {
    feed_cost: string;
    direct_expenses: string;
    total_cost: string;
    revenue: string;
    margin: string;
    margin_per_head_sold: string | null;
  };
}

// --- Stocks et alimentation ----------------------------------------------------

export interface Input {
  id: number;
  name: string;
  category: Labelled;
  unit: string;
  quantity_available: string;
  alert_threshold: string;
  is_critical: boolean;
  unit_price: string;
  stock_value: string;
  package_size: string | null;
  lead_time_days: number;
  is_active: boolean;
  can: { update: boolean; delete: boolean; record_movement: boolean };
}

export interface StockMovement {
  id: number;
  input_id: number;
  type: Labelled<'initial' | 'entry' | 'exit' | 'consumption' | 'adjustment'>;
  quantity: string;
  stock_before: string;
  stock_after: string;
  unit_price: string | null;
  reason: string | null;
  moved_at: string;
  batch: { id: number; code: string } | null;
  user: { id: number; name: string };
  seal: { previous_hash: string; hash: string };
}

export interface LedgerReport {
  input_id: number;
  input_name: string;
  intact: boolean;
  movements_checked: number;
  problems: { movement_id: number | null; problem: string }[];
}

export interface FeedDistribution {
  id: number;
  quantity_kg: string;
  distributed_at: string;
  notes: string | null;
  batch: { id: number; code: string };
  input: { id: number; name: string };
  user: { id: number; name: string };
  stock_movement?: { id: number; stock_after: string; hash: string };
}

export interface StockForecast {
  input: {
    id: number;
    name: string;
    unit: string;
    quantity_available: string;
    lead_time_days: number;
  };
  status: ForecastStatus;
  method: Labelled;
  avg_daily_consumption: string;
  days_remaining: string | null;
  stockout_on: string | null;
  order_deadline_on: string | null;
  suggested_order_quantity: string;
  computed_at: string;
}

// --- Activités et finances -----------------------------------------------------

export interface Activity {
  id: number;
  type: Labelled;
  performed_at: string;
  description: string | null;
  cost: string;
  batch: { id: number; code: string; building: { id: number; code: string } | null };
  user: { id: number; name: string };
  expense_id?: number | null;
  can: { update: boolean; delete: boolean };
}

export interface FinanceEntry {
  id: number;
  category: Labelled;
  label: string;
  amount: string;
  spent_on?: string;
  received_on?: string;
  origin: 'manual' | 'purchase' | 'activity' | 'sale';
  batch: { id: number; code: string } | null;
  user: { id: number; name: string };
  can: { update: boolean };
}

export interface FinanceSummary {
  period: { from: string | null; to: string | null };
  expenses: { total: string; by_category: { value: string; label: string; total: string }[] };
  revenues: { total: string; by_category: { value: string; label: string; total: string }[] };
  margin: string;
  margin_rate: string | null;
}

// --- Administration --------------------------------------------------------------

export interface Farm {
  id: number;
  name: string;
  location: string;
  type: Labelled;
  capacity: number;
  status: Labelled<'active' | 'suspended' | 'archived'>;
  target_coverage_days: number;
  manager: { id: number; name: string } | null;
  users_count?: number;
}
