// User types
export interface User {
  id: number;
  name: string;
  email: string;
  created_at: string;
  updated_at: string;
}

// Project types
export interface Project {
  id: number;
  user_id: number;
  name: string;
  description: string | null;
  database_type: DatabaseType;
  settings: Record<string, unknown> | null;
  created_at: string;
  updated_at: string;
  tables_count?: number;
  tables?: SchemaTable[];
  relationships?: SchemaRelationship[];
}

export type DatabaseType = 'mysql' | 'postgresql' | 'sqlite' | 'sqlserver';

// Table types
export interface SchemaTable {
  id: number;
  project_id: number;
  name: string;
  comment: string | null;
  position: Position | null;
  color: string | null;
  columns: SchemaColumn[];
  indexes?: SchemaIndex[];
  created_at: string;
  updated_at: string;
}

export interface Position {
  x: number;
  y: number;
}

// Column types
export interface SchemaColumn {
  id: number;
  schema_table_id: number;
  name: string;
  type: string;
  length: string | null;
  nullable: boolean;
  default_value: string | null;
  is_primary_key: boolean;
  is_unique: boolean;
  is_auto_increment: boolean;
  is_unsigned: boolean;
  comment: string | null;
  order: number;
  created_at?: string;
  updated_at?: string;
}

// Relationship types
export interface SchemaRelationship {
  id: number;
  project_id: number;
  from_table_id: number;
  to_table_id: number;
  from_column_id: number;
  to_column_id: number;
  type: RelationshipType;
  name: string | null;
  on_delete: CascadeAction;
  on_update: CascadeAction;
  created_at?: string;
  updated_at?: string;
}

export type RelationshipType = 'one-to-one' | 'one-to-many' | 'many-to-many';
export type CascadeAction = 'cascade' | 'set null' | 'restrict' | 'no action';

// Index types
export interface SchemaIndex {
  id: number;
  schema_table_id: number;
  name: string;
  type: IndexType;
  columns: string[];
}

export type IndexType = 'index' | 'unique' | 'fulltext' | 'spatial';

// API Response types
export interface ApiResponse<T> {
  message?: string;
  data?: T;
  errors?: Record<string, string[]>;
}

export interface PaginatedResponse<T> {
  data: T[];
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
}

// Auth types
export interface LoginCredentials {
  email: string;
  password: string;
}

export interface RegisterData {
  name: string;
  email: string;
  password: string;
  password_confirmation: string;
}

export interface AuthResponse {
  user: User;
  token: string;
  token_type: string;
}

// Import/Export types
export interface SqlImportResult {
  stats: {
    tables_created: number;
    relationships_created: number;
  };
  tables: SchemaTable[];
  relationships: SchemaRelationship[];
}

export interface CsvParseResult {
  table_name: string;
  columns: CsvColumnInference[];
  row_count: number;
  detected_delimiter: string;
}

export interface CsvColumnInference {
  name: string;
  original_name: string;
  type: string;
  length: string | null;
  nullable: boolean;
  is_primary_key: boolean;
  is_unique: boolean;
  is_auto_increment: boolean;
  is_unsigned: boolean;
  default_value: string | null;
  comment: string | null;
  order: number;
  sample_values: string[];
}

// AI types
export interface RelationshipSuggestion {
  from_table_id: number;
  from_table_name: string;
  to_table_id: number;
  to_table_name: string;
  from_column_id: number;
  from_column_name: string;
  to_column_id: number;
  to_column_name: string;
  type: RelationshipType;
  confidence: number;
  reason: string;
}

export interface TypeInferenceSuggestion {
  column_name: string;
  current_type: string;
  current_length: string | null;
  suggested_type: string;
  suggested_length: string | null;
  reason: string;
  confidence: number;
}

export interface IndexSuggestion {
  columns: string[];
  type: IndexType;
  reason: string;
  confidence: number;
}

// React Flow types
export interface TableNodeData {
  table: SchemaTable;
  onEditTable: (table: SchemaTable) => void;
  onDeleteTable: (tableId: number) => void;
  onAddColumn: (tableId: number) => void;
  onEditColumn: (column: SchemaColumn) => void;
  onDeleteColumn: (columnId: number) => void;
}
