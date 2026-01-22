import { create } from 'zustand';
import { persist } from 'zustand/middleware';
import type { User, Project, SchemaTable, SchemaRelationship } from '@/types';
import api from '@/lib/api';

interface AuthState {
  user: User | null;
  isAuthenticated: boolean;
  isLoading: boolean;
  login: (email: string, password: string) => Promise<void>;
  register: (name: string, email: string, password: string) => Promise<void>;
  logout: () => Promise<void>;
  checkAuth: () => Promise<void>;
}

interface ProjectState {
  projects: Project[];
  currentProject: Project | null;
  isLoading: boolean;
  error: string | null;
  fetchProjects: () => Promise<void>;
  fetchProject: (id: number) => Promise<void>;
  createProject: (name: string, description: string, databaseType: string) => Promise<Project>;
  updateProject: (id: number, data: Partial<Project>) => Promise<void>;
  deleteProject: (id: number) => Promise<void>;
  duplicateProject: (id: number) => Promise<Project>;
  setCurrentProject: (project: Project | null) => void;
}

interface SchemaState {
  tables: SchemaTable[];
  relationships: SchemaRelationship[];
  selectedTableId: number | null;
  selectedColumnId: number | null;
  isLoading: boolean;
  
  // Table operations
  addTable: (table: SchemaTable) => void;
  updateTable: (id: number, data: Partial<SchemaTable>) => void;
  removeTable: (id: number) => void;
  setTables: (tables: SchemaTable[]) => void;
  
  // Relationship operations
  addRelationship: (relationship: SchemaRelationship) => void;
  updateRelationship: (id: number, data: Partial<SchemaRelationship>) => void;
  removeRelationship: (id: number) => void;
  setRelationships: (relationships: SchemaRelationship[]) => void;
  
  // Selection
  selectTable: (id: number | null) => void;
  selectColumn: (id: number | null) => void;
  
  // Utilities
  clearSchema: () => void;
  getTableById: (id: number) => SchemaTable | undefined;
  getColumnById: (tableId: number, columnId: number) => SchemaTable['columns'][0] | undefined;
}

interface UIState {
  sidebarOpen: boolean;
  rightPanelOpen: boolean;
  activeModal: string | null;
  modalData: unknown;
  
  toggleSidebar: () => void;
  toggleRightPanel: () => void;
  openModal: (modal: string, data?: unknown) => void;
  closeModal: () => void;
}

// Auth Store
export const useAuthStore = create<AuthState>()(
  persist(
    (set) => ({
      user: null,
      isAuthenticated: false,
      isLoading: true,

      login: async (email, password) => {
        const response = await api.login({ email, password });
        set({ user: response.user, isAuthenticated: true });
      },

      register: async (name, email, password) => {
        const response = await api.register({
          name,
          email,
          password,
          password_confirmation: password,
        });
        set({ user: response.user, isAuthenticated: true });
      },

      logout: async () => {
        await api.logout();
        set({ user: null, isAuthenticated: false });
      },

      checkAuth: async () => {
        set({ isLoading: true });
        try {
          if (api.isAuthenticated()) {
            const user = await api.getCurrentUser();
            set({ user, isAuthenticated: true, isLoading: false });
          } else {
            set({ isLoading: false });
          }
        } catch {
          api.clearAuth();
          set({ user: null, isAuthenticated: false, isLoading: false });
        }
      },
    }),
    {
      name: 'auth-storage',
      partialize: (state) => ({ isAuthenticated: state.isAuthenticated }),
    }
  )
);

// Project Store
export const useProjectStore = create<ProjectState>((set, get) => ({
  projects: [],
  currentProject: null,
  isLoading: false,
  error: null,

  fetchProjects: async () => {
    set({ isLoading: true, error: null });
    try {
      const response = await api.getProjects();
      set({ projects: response.data, isLoading: false });
    } catch (error) {
      set({ error: 'Failed to fetch projects', isLoading: false });
    }
  },

  fetchProject: async (id) => {
    set({ isLoading: true, error: null });
    try {
      const project = await api.getProject(id);
      set({ currentProject: project, isLoading: false });
    } catch (error) {
      set({ error: 'Failed to fetch project', isLoading: false });
    }
  },

  createProject: async (name, description, databaseType) => {
    const project = await api.createProject({
      name,
      description,
      database_type: databaseType as Project['database_type'],
    });
    set((state) => ({ projects: [project, ...state.projects] }));
    return project;
  },

  updateProject: async (id, data) => {
    const updated = await api.updateProject(id, data);
    set((state) => ({
      projects: state.projects.map((p) => (p.id === id ? { ...p, ...updated } : p)),
      currentProject: state.currentProject?.id === id ? { ...state.currentProject, ...updated } : state.currentProject,
    }));
  },

  deleteProject: async (id) => {
    await api.deleteProject(id);
    set((state) => ({
      projects: state.projects.filter((p) => p.id !== id),
      currentProject: state.currentProject?.id === id ? null : state.currentProject,
    }));
  },

  duplicateProject: async (id) => {
    const project = await api.duplicateProject(id);
    set((state) => ({ projects: [project, ...state.projects] }));
    return project;
  },

  setCurrentProject: (project) => set({ currentProject: project }),
}));

// Schema Store
export const useSchemaStore = create<SchemaState>((set, get) => ({
  tables: [],
  relationships: [],
  selectedTableId: null,
  selectedColumnId: null,
  isLoading: false,

  addTable: (table) =>
    set((state) => ({ tables: [...state.tables, table] })),

  updateTable: (id, data) =>
    set((state) => ({
      tables: state.tables.map((t) => (t.id === id ? { ...t, ...data } : t)),
    })),

  removeTable: (id) =>
    set((state) => ({
      tables: state.tables.filter((t) => t.id !== id),
      relationships: state.relationships.filter(
        (r) => r.from_table_id !== id && r.to_table_id !== id
      ),
      selectedTableId: state.selectedTableId === id ? null : state.selectedTableId,
    })),

  setTables: (tables) => set({ tables }),

  addRelationship: (relationship) =>
    set((state) => ({ relationships: [...state.relationships, relationship] })),

  updateRelationship: (id, data) =>
    set((state) => ({
      relationships: state.relationships.map((r) =>
        r.id === id ? { ...r, ...data } : r
      ),
    })),

  removeRelationship: (id) =>
    set((state) => ({
      relationships: state.relationships.filter((r) => r.id !== id),
    })),

  setRelationships: (relationships) => set({ relationships }),

  selectTable: (id) => set({ selectedTableId: id, selectedColumnId: null }),

  selectColumn: (id) => set({ selectedColumnId: id }),

  clearSchema: () =>
    set({
      tables: [],
      relationships: [],
      selectedTableId: null,
      selectedColumnId: null,
    }),

  getTableById: (id) => get().tables.find((t) => t.id === id),

  getColumnById: (tableId, columnId) => {
    const table = get().tables.find((t) => t.id === tableId);
    return table?.columns.find((c) => c.id === columnId);
  },
}));

// UI Store
export const useUIStore = create<UIState>((set) => ({
  sidebarOpen: true,
  rightPanelOpen: true,
  activeModal: null,
  modalData: null,

  toggleSidebar: () => set((state) => ({ sidebarOpen: !state.sidebarOpen })),

  toggleRightPanel: () =>
    set((state) => ({ rightPanelOpen: !state.rightPanelOpen })),

  openModal: (modal, data = null) => set({ activeModal: modal, modalData: data }),

  closeModal: () => set({ activeModal: null, modalData: null }),
}));
