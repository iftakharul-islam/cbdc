import axios, { AxiosError, AxiosInstance, AxiosRequestConfig } from 'axios';
import type {
  User,
  Project,
  SchemaTable,
  SchemaColumn,
  SchemaRelationship,
  LoginCredentials,
  RegisterData,
  AuthResponse,
  PaginatedResponse,
  SqlImportResult,
  CsvParseResult,
  RelationshipSuggestion,
  TypeInferenceSuggestion,
  IndexSuggestion,
  Position,
  RelationshipType,
  CascadeAction,
  DatabaseType,
} from '@/types';

const API_BASE_URL = import.meta.env.VITE_API_URL || '/api';

class ApiClient {
  private client: AxiosInstance;
  private token: string | null = null;

  constructor() {
    this.client = axios.create({
      baseURL: API_BASE_URL,
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
      },
    });

    // Load token from localStorage
    this.token = localStorage.getItem('auth_token');
    if (this.token) {
      this.setAuthToken(this.token);
    }

    // Response interceptor for error handling
    this.client.interceptors.response.use(
      (response) => response,
      (error: AxiosError) => {
        if (error.response?.status === 401) {
          this.clearAuth();
          window.location.href = '/login';
        }
        return Promise.reject(error);
      }
    );
  }

  setAuthToken(token: string) {
    this.token = token;
    this.client.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    localStorage.setItem('auth_token', token);
  }

  clearAuth() {
    this.token = null;
    delete this.client.defaults.headers.common['Authorization'];
    localStorage.removeItem('auth_token');
  }

  isAuthenticated(): boolean {
    return !!this.token;
  }

  // Auth endpoints
  async register(data: RegisterData): Promise<AuthResponse> {
    const response = await this.client.post<AuthResponse>('/auth/register', data);
    this.setAuthToken(response.data.token);
    return response.data;
  }

  async login(credentials: LoginCredentials): Promise<AuthResponse> {
    const response = await this.client.post<AuthResponse>('/auth/login', credentials);
    this.setAuthToken(response.data.token);
    return response.data;
  }

  async logout(): Promise<void> {
    await this.client.post('/auth/logout');
    this.clearAuth();
  }

  async getCurrentUser(): Promise<User> {
    const response = await this.client.get<{ user: User }>('/auth/user');
    return response.data.user;
  }

  async updateProfile(data: Partial<User>): Promise<User> {
    const response = await this.client.put<{ user: User }>('/auth/profile', data);
    return response.data.user;
  }

  async changePassword(currentPassword: string, newPassword: string): Promise<void> {
    await this.client.put('/auth/password', {
      current_password: currentPassword,
      password: newPassword,
      password_confirmation: newPassword,
    });
  }

  // Projects endpoints
  async getProjects(page = 1): Promise<PaginatedResponse<Project>> {
    const response = await this.client.get<PaginatedResponse<Project>>('/projects', {
      params: { page },
    });
    return response.data;
  }

  async getProject(id: number): Promise<Project> {
    const response = await this.client.get<{ project: Project }>(`/projects/${id}`);
    return response.data.project;
  }

  async createProject(data: {
    name: string;
    description?: string;
    database_type: DatabaseType;
  }): Promise<Project> {
    const response = await this.client.post<{ project: Project }>('/projects', data);
    return response.data.project;
  }

  async updateProject(id: number, data: Partial<Project>): Promise<Project> {
    const response = await this.client.put<{ project: Project }>(`/projects/${id}`, data);
    return response.data.project;
  }

  async deleteProject(id: number): Promise<void> {
    await this.client.delete(`/projects/${id}`);
  }

  async duplicateProject(id: number): Promise<Project> {
    const response = await this.client.post<{ project: Project }>(`/projects/${id}/duplicate`);
    return response.data.project;
  }

  // Tables endpoints
  async createTable(data: {
    project_id: number;
    name: string;
    comment?: string;
    position?: Position;
    color?: string;
  }): Promise<SchemaTable> {
    const response = await this.client.post<{ table: SchemaTable }>('/tables', data);
    return response.data.table;
  }

  async getTable(id: number): Promise<SchemaTable> {
    const response = await this.client.get<{ table: SchemaTable }>(`/tables/${id}`);
    return response.data.table;
  }

  async updateTable(id: number, data: Partial<SchemaTable>): Promise<SchemaTable> {
    const response = await this.client.put<{ table: SchemaTable }>(`/tables/${id}`, data);
    return response.data.table;
  }

  async deleteTable(id: number): Promise<void> {
    await this.client.delete(`/tables/${id}`);
  }

  async updateTablePositions(
    projectId: number,
    positions: { id: number; position: Position }[]
  ): Promise<void> {
    await this.client.post('/tables/positions', {
      project_id: projectId,
      positions,
    });
  }

  // Columns endpoints
  async createColumn(data: {
    schema_table_id: number;
    name: string;
    type: string;
    length?: string;
    nullable?: boolean;
    default_value?: string;
    is_primary_key?: boolean;
    is_unique?: boolean;
    is_auto_increment?: boolean;
    is_unsigned?: boolean;
    comment?: string;
  }): Promise<SchemaColumn> {
    const response = await this.client.post<{ column: SchemaColumn }>('/columns', data);
    return response.data.column;
  }

  async createColumnsBatch(
    tableId: number,
    columns: Omit<SchemaColumn, 'id' | 'schema_table_id' | 'created_at' | 'updated_at'>[]
  ): Promise<SchemaColumn[]> {
    const response = await this.client.post<{ columns: SchemaColumn[] }>('/columns/batch', {
      schema_table_id: tableId,
      columns,
    });
    return response.data.columns;
  }

  async updateColumn(id: number, data: Partial<SchemaColumn>): Promise<SchemaColumn> {
    const response = await this.client.put<{ column: SchemaColumn }>(`/columns/${id}`, data);
    return response.data.column;
  }

  async deleteColumn(id: number): Promise<void> {
    await this.client.delete(`/columns/${id}`);
  }

  async reorderColumns(tableId: number, columnIds: number[]): Promise<void> {
    await this.client.post('/columns/reorder', {
      schema_table_id: tableId,
      column_ids: columnIds,
    });
  }

  // Relationships endpoints
  async createRelationship(data: {
    project_id: number;
    from_table_id: number;
    to_table_id: number;
    from_column_id: number;
    to_column_id: number;
    type: RelationshipType;
    name?: string;
    on_delete?: CascadeAction;
    on_update?: CascadeAction;
  }): Promise<SchemaRelationship> {
    const response = await this.client.post<{ relationship: SchemaRelationship }>(
      '/relationships',
      data
    );
    return response.data.relationship;
  }

  async updateRelationship(
    id: number,
    data: Partial<SchemaRelationship>
  ): Promise<SchemaRelationship> {
    const response = await this.client.put<{ relationship: SchemaRelationship }>(
      `/relationships/${id}`,
      data
    );
    return response.data.relationship;
  }

  async deleteRelationship(id: number): Promise<void> {
    await this.client.delete(`/relationships/${id}`);
  }

  async getProjectRelationships(projectId: number): Promise<SchemaRelationship[]> {
    const response = await this.client.get<{ relationships: SchemaRelationship[] }>(
      `/projects/${projectId}/relationships`
    );
    return response.data.relationships;
  }

  // Import endpoints
  async importSql(projectId: number, sql: string): Promise<SqlImportResult> {
    const response = await this.client.post<SqlImportResult>('/import/sql', {
      project_id: projectId,
      sql,
    });
    return response.data;
  }

  async parseSql(sql: string): Promise<{ tables: Record<string, unknown> }> {
    const response = await this.client.post('/import/sql/parse', { sql });
    return response.data;
  }

  async importCsv(
    projectId: number,
    file: File,
    tableName?: string,
    position?: Position
  ): Promise<{ table: SchemaTable }> {
    const formData = new FormData();
    formData.append('project_id', projectId.toString());
    formData.append('file', file);
    if (tableName) formData.append('table_name', tableName);
    if (position) {
      formData.append('position[x]', position.x.toString());
      formData.append('position[y]', position.y.toString());
    }

    const response = await this.client.post('/import/csv', formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    return response.data;
  }

  async parseCsv(file: File, tableName?: string): Promise<CsvParseResult> {
    const formData = new FormData();
    formData.append('file', file);
    if (tableName) formData.append('table_name', tableName);

    const response = await this.client.post<{ schema: CsvParseResult }>('/import/csv/parse', formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    return response.data.schema;
  }

  async importJson(projectId: number, schema: unknown): Promise<void> {
    await this.client.post('/import/json', {
      project_id: projectId,
      schema,
    });
  }

  // Export endpoints
  async exportSql(projectId: number): Promise<string> {
    const response = await this.client.get(`/export/projects/${projectId}/sql`, {
      responseType: 'text',
    });
    return response.data;
  }

  async previewSql(projectId: number): Promise<{ sql: string; database_type: string }> {
    const response = await this.client.get(`/export/projects/${projectId}/sql/preview`);
    return response.data;
  }

  async exportJson(projectId: number): Promise<Project> {
    const response = await this.client.get(`/export/projects/${projectId}/json`);
    return response.data;
  }

  async exportCsv(projectId: number): Promise<string> {
    const response = await this.client.get(`/export/projects/${projectId}/csv`, {
      responseType: 'text',
    });
    return response.data;
  }

  async exportLaravelMigration(projectId: number): Promise<string> {
    const response = await this.client.get(`/export/projects/${projectId}/laravel`, {
      responseType: 'text',
    });
    return response.data;
  }

  async previewLaravelMigration(projectId: number): Promise<{ migrations: string }> {
    const response = await this.client.get(`/export/projects/${projectId}/laravel/preview`);
    return response.data;
  }

  // AI endpoints
  async detectRelationships(projectId: number): Promise<{
    suggestions: RelationshipSuggestion[];
    total_detected: number;
    new_suggestions: number;
  }> {
    const response = await this.client.get(`/ai/projects/${projectId}/detect-relationships`);
    return response.data;
  }

  async applyRelationships(
    projectId: number,
    relationships: {
      from_table_id: number;
      to_table_id: number;
      from_column_id: number;
      to_column_id: number;
      type: RelationshipType;
    }[]
  ): Promise<{ relationships: SchemaRelationship[] }> {
    const response = await this.client.post(`/ai/projects/${projectId}/apply-relationships`, {
      relationships,
    });
    return response.data;
  }

  async inferDataTypes(
    columns: { name: string; type?: string; length?: string }[],
    tableName?: string
  ): Promise<{ suggestions: TypeInferenceSuggestion[] }> {
    const response = await this.client.post('/ai/infer-types', {
      columns,
      table_name: tableName,
    });
    return response.data;
  }

  async suggestIndexes(tableId: number): Promise<{ suggestions: IndexSuggestion[] }> {
    const response = await this.client.get(`/ai/tables/${tableId}/suggest-indexes`);
    return response.data;
  }

  async suggestNormalization(projectId: number): Promise<{ suggestions: unknown[] }> {
    const response = await this.client.get(`/ai/projects/${projectId}/suggest-normalization`);
    return response.data;
  }

  async generateFromDescription(description: string): Promise<{
    suggestions: { name: string; columns: Partial<SchemaColumn>[] }[];
  }> {
    const response = await this.client.post('/ai/generate-from-description', { description });
    return response.data;
  }
}

export const api = new ApiClient();
export default api;
