import React, { useState, useEffect, useCallback } from 'react';
import { useParams, useNavigate } from 'react-router-dom';
import { Connection } from '@xyflow/react';
import {
  PlusIcon,
  ArrowDownTrayIcon,
  ArrowUpTrayIcon,
  SparklesIcon,
  Cog6ToothIcon,
  ArrowLeftIcon,
} from '@heroicons/react/24/outline';
import { useProjectStore, useSchemaStore, useUIStore } from '@/stores/useStore';
import SchemaCanvas from '@/components/flow/SchemaCanvas';
import TableModal from '@/components/modals/TableModal';
import ColumnModal from '@/components/modals/ColumnModal';
import ImportModal from '@/components/modals/ImportModal';
import ExportModal from '@/components/modals/ExportModal';
import Button from '@/components/ui/Button';
import Modal from '@/components/ui/Modal';
import Select from '@/components/ui/Select';
import api from '@/lib/api';
import toast from 'react-hot-toast';
import type { SchemaTable, SchemaColumn, RelationshipType, Position } from '@/types';

export default function SchemaEditor() {
  const { id } = useParams<{ id: string }>();
  const navigate = useNavigate();
  const projectId = parseInt(id || '0');

  const { currentProject, fetchProject, isLoading: projectLoading } = useProjectStore();
  const { 
    tables, 
    relationships, 
    setTables, 
    setRelationships, 
    addTable, 
    updateTable, 
    removeTable,
    addRelationship,
    removeRelationship,
    clearSchema 
  } = useSchemaStore();
  const { openModal, closeModal, activeModal, modalData } = useUIStore();

  // Modal states
  const [showTableModal, setShowTableModal] = useState(false);
  const [showColumnModal, setShowColumnModal] = useState(false);
  const [showImportModal, setShowImportModal] = useState(false);
  const [showExportModal, setShowExportModal] = useState(false);
  const [showRelationshipModal, setShowRelationshipModal] = useState(false);
  const [showAIModal, setShowAIModal] = useState(false);

  // Edit states
  const [editingTable, setEditingTable] = useState<SchemaTable | null>(null);
  const [editingColumn, setEditingColumn] = useState<SchemaColumn | null>(null);
  const [activeTableId, setActiveTableId] = useState<number | null>(null);
  const [tablePosition, setTablePosition] = useState<Position | undefined>();

  // Relationship creation state
  const [pendingConnection, setPendingConnection] = useState<Connection | null>(null);
  const [relationshipType, setRelationshipType] = useState<RelationshipType>('one-to-many');

  // AI suggestions
  const [aiSuggestions, setAiSuggestions] = useState<unknown[]>([]);
  const [isLoadingAI, setIsLoadingAI] = useState(false);

  // Load project data
  useEffect(() => {
    if (projectId) {
      fetchProject(projectId);
    }
    return () => clearSchema();
  }, [projectId, fetchProject, clearSchema]);

  // Set tables and relationships when project loads
  useEffect(() => {
    if (currentProject) {
      setTables(currentProject.tables || []);
      setRelationships(currentProject.relationships || []);
    }
  }, [currentProject, setTables, setRelationships]);

  // Handle table edit
  const handleTableEdit = useCallback((table: SchemaTable) => {
    setEditingTable(table);
    setShowTableModal(true);
  }, []);

  // Handle table delete
  const handleTableDelete = useCallback(async (tableId: number) => {
    if (!confirm('Delete this table and all its columns?')) return;
    
    try {
      await api.deleteTable(tableId);
      removeTable(tableId);
      toast.success('Table deleted');
    } catch (error) {
      toast.error('Failed to delete table');
    }
  }, [removeTable]);

  // Handle column add
  const handleColumnAdd = useCallback((tableId: number) => {
    setActiveTableId(tableId);
    setEditingColumn(null);
    setShowColumnModal(true);
  }, []);

  // Handle column edit
  const handleColumnEdit = useCallback((column: SchemaColumn) => {
    setActiveTableId(column.schema_table_id);
    setEditingColumn(column);
    setShowColumnModal(true);
  }, []);

  // Handle column delete
  const handleColumnDelete = useCallback(async (columnId: number) => {
    if (!confirm('Delete this column?')) return;
    
    try {
      await api.deleteColumn(columnId);
      // Refresh project to get updated tables
      fetchProject(projectId);
      toast.success('Column deleted');
    } catch (error) {
      toast.error('Failed to delete column');
    }
  }, [fetchProject, projectId]);

  // Handle relationship create from canvas connection
  const handleRelationshipCreate = useCallback((connection: Connection) => {
    setPendingConnection(connection);
    setShowRelationshipModal(true);
  }, []);

  // Confirm relationship creation
  const confirmRelationship = async () => {
    if (!pendingConnection) return;

    const sourceTableId = parseInt(pendingConnection.source?.replace('table-', '') || '0');
    const targetTableId = parseInt(pendingConnection.target?.replace('table-', '') || '0');
    const sourceColumnId = parseInt(pendingConnection.sourceHandle?.replace('-source', '') || '0');
    const targetColumnId = parseInt(pendingConnection.targetHandle?.replace('-target', '') || '0');

    try {
      const relationship = await api.createRelationship({
        project_id: projectId,
        from_table_id: sourceTableId,
        to_table_id: targetTableId,
        from_column_id: sourceColumnId,
        to_column_id: targetColumnId,
        type: relationshipType,
      });
      addRelationship(relationship);
      toast.success('Relationship created');
    } catch (err: unknown) {
      const error = err as { response?: { data?: { message?: string } } };
      toast.error(error.response?.data?.message || 'Failed to create relationship');
    } finally {
      setPendingConnection(null);
      setShowRelationshipModal(false);
    }
  };

  // Handle relationship delete
  const handleRelationshipDelete = useCallback(async (relationshipId: number) => {
    try {
      await api.deleteRelationship(relationshipId);
      removeRelationship(relationshipId);
      toast.success('Relationship deleted');
    } catch (error) {
      toast.error('Failed to delete relationship');
    }
  }, [removeRelationship]);

  // Handle table created/updated
  const handleTableSuccess = (table: SchemaTable) => {
    if (editingTable) {
      updateTable(table.id, table);
    } else {
      addTable(table);
    }
    setEditingTable(null);
  };

  // Handle column created/updated
  const handleColumnSuccess = () => {
    fetchProject(projectId);
    setEditingColumn(null);
  };

  // Handle import success
  const handleImportSuccess = () => {
    fetchProject(projectId);
  };

  // AI: Detect relationships
  const handleDetectRelationships = async () => {
    setIsLoadingAI(true);
    try {
      const result = await api.detectRelationships(projectId);
      setAiSuggestions(result.suggestions);
      setShowAIModal(true);
    } catch (error) {
      toast.error('Failed to detect relationships');
    } finally {
      setIsLoadingAI(false);
    }
  };

  // Apply AI suggestions
  const handleApplyAISuggestions = async (suggestions: unknown[]) => {
    try {
      await api.applyRelationships(projectId, suggestions as Parameters<typeof api.applyRelationships>[1]);
      fetchProject(projectId);
      setShowAIModal(false);
      toast.success('Relationships applied');
    } catch (error) {
      toast.error('Failed to apply relationships');
    }
  };

  // Add new table
  const handleAddTable = () => {
    setEditingTable(null);
    setTablePosition(undefined);
    setShowTableModal(true);
  };

  // Drag start for new table
  const onDragStart = (event: React.DragEvent) => {
    event.dataTransfer.setData('application/reactflow', 'newTable');
    event.dataTransfer.effectAllowed = 'move';
  };

  if (projectLoading || !currentProject) {
    return (
      <div className="min-h-screen bg-slate-900 flex items-center justify-center">
        <div className="animate-spin h-10 w-10 border-4 border-primary-500 border-t-transparent rounded-full" />
      </div>
    );
  }

  return (
    <div className="min-h-screen bg-slate-900 flex flex-col">
      {/* Header */}
      <header className="h-14 bg-slate-800 border-b border-slate-700 flex items-center justify-between px-4">
        <div className="flex items-center gap-4">
          <button
            onClick={() => navigate('/projects')}
            className="p-2 rounded-lg hover:bg-slate-700 transition-colors"
          >
            <ArrowLeftIcon className="w-5 h-5 text-slate-300" />
          </button>
          <div>
            <h1 className="font-semibold text-white">{currentProject.name}</h1>
            <p className="text-xs text-slate-400">{currentProject.database_type.toUpperCase()}</p>
          </div>
        </div>

        <div className="flex items-center gap-2">
          {/* Draggable new table button */}
          <div
            draggable
            onDragStart={onDragStart}
            className="cursor-grab active:cursor-grabbing"
          >
            <Button
              size="sm"
              variant="secondary"
              leftIcon={<PlusIcon className="w-4 h-4" />}
              onClick={handleAddTable}
            >
              Add Table
            </Button>
          </div>

          <Button
            size="sm"
            variant="ghost"
            leftIcon={<ArrowUpTrayIcon className="w-4 h-4" />}
            onClick={() => setShowImportModal(true)}
          >
            Import
          </Button>

          <Button
            size="sm"
            variant="ghost"
            leftIcon={<ArrowDownTrayIcon className="w-4 h-4" />}
            onClick={() => setShowExportModal(true)}
          >
            Export
          </Button>

          <Button
            size="sm"
            variant="ghost"
            leftIcon={<SparklesIcon className="w-4 h-4" />}
            onClick={handleDetectRelationships}
            isLoading={isLoadingAI}
          >
            AI Suggest
          </Button>
        </div>
      </header>

      {/* Canvas */}
      <div className="flex-1">
        <SchemaCanvas
          projectId={projectId}
          tables={tables}
          relationships={relationships}
          onTableEdit={handleTableEdit}
          onTableDelete={handleTableDelete}
          onColumnAdd={handleColumnAdd}
          onColumnEdit={handleColumnEdit}
          onColumnDelete={handleColumnDelete}
          onRelationshipCreate={handleRelationshipCreate}
          onRelationshipDelete={handleRelationshipDelete}
        />
      </div>

      {/* Modals */}
      <TableModal
        isOpen={showTableModal}
        onClose={() => {
          setShowTableModal(false);
          setEditingTable(null);
        }}
        projectId={projectId}
        table={editingTable}
        position={tablePosition}
        onSuccess={handleTableSuccess}
      />

      <ColumnModal
        isOpen={showColumnModal}
        onClose={() => {
          setShowColumnModal(false);
          setEditingColumn(null);
        }}
        tableId={activeTableId || 0}
        column={editingColumn}
        onSuccess={handleColumnSuccess}
      />

      <ImportModal
        isOpen={showImportModal}
        onClose={() => setShowImportModal(false)}
        projectId={projectId}
        onSuccess={handleImportSuccess}
      />

      <ExportModal
        isOpen={showExportModal}
        onClose={() => setShowExportModal(false)}
        projectId={projectId}
        projectName={currentProject.name}
      />

      {/* Relationship type modal */}
      <Modal
        isOpen={showRelationshipModal}
        onClose={() => {
          setShowRelationshipModal(false);
          setPendingConnection(null);
        }}
        title="Create Relationship"
        description="Define the relationship type between these tables"
      >
        <div className="space-y-4">
          <Select
            label="Relationship Type"
            value={relationshipType}
            onChange={(e) => setRelationshipType(e.target.value as RelationshipType)}
            options={[
              { value: 'one-to-one', label: 'One to One (1:1)' },
              { value: 'one-to-many', label: 'One to Many (1:N)' },
              { value: 'many-to-many', label: 'Many to Many (N:N)' },
            ]}
          />
          <div className="flex justify-end gap-3 pt-4 border-t border-slate-700">
            <Button
              variant="ghost"
              onClick={() => {
                setShowRelationshipModal(false);
                setPendingConnection(null);
              }}
            >
              Cancel
            </Button>
            <Button onClick={confirmRelationship}>Create</Button>
          </div>
        </div>
      </Modal>

      {/* AI Suggestions Modal */}
      <Modal
        isOpen={showAIModal}
        onClose={() => setShowAIModal(false)}
        title="AI Relationship Suggestions"
        description="Detected potential relationships in your schema"
        size="lg"
      >
        <div className="space-y-4">
          {aiSuggestions.length === 0 ? (
            <p className="text-slate-400 text-center py-4">
              No new relationship suggestions found
            </p>
          ) : (
            <>
              <div className="max-h-64 overflow-auto space-y-2">
                {(aiSuggestions as Array<{from_table_name: string; from_column_name: string; to_table_name: string; to_column_name: string; type: string; confidence: number; reason: string}>).map((suggestion, index) => (
                  <div
                    key={index}
                    className="p-3 bg-slate-700 rounded-lg"
                  >
                    <div className="flex items-center justify-between mb-1">
                      <span className="font-medium text-white">
                        {suggestion.from_table_name}.{suggestion.from_column_name} →{' '}
                        {suggestion.to_table_name}.{suggestion.to_column_name}
                      </span>
                      <span className="text-xs px-2 py-0.5 bg-primary-600/30 text-primary-300 rounded">
                        {suggestion.type}
                      </span>
                    </div>
                    <p className="text-xs text-slate-400">{suggestion.reason}</p>
                    <p className="text-xs text-slate-500 mt-1">
                      Confidence: {Math.round(suggestion.confidence * 100)}%
                    </p>
                  </div>
                ))}
              </div>
              <div className="flex justify-end gap-3 pt-4 border-t border-slate-700">
                <Button variant="ghost" onClick={() => setShowAIModal(false)}>
                  Cancel
                </Button>
                <Button onClick={() => handleApplyAISuggestions(aiSuggestions)}>
                  Apply All
                </Button>
              </div>
            </>
          )}
        </div>
      </Modal>
    </div>
  );
}
