import React, { useCallback, useMemo, useRef, useEffect } from 'react';
import {
  ReactFlow,
  Controls,
  MiniMap,
  Background,
  BackgroundVariant,
  useNodesState,
  useEdgesState,
  addEdge,
  Connection,
  Node,
  Edge,
  NodeTypes,
  EdgeTypes,
  useReactFlow,
  ReactFlowProvider,
} from '@xyflow/react';
import '@xyflow/react/dist/style.css';

import TableNode from './TableNode';
import RelationshipEdge from './RelationshipEdge';
import type { SchemaTable, SchemaRelationship, SchemaColumn, TableNodeData } from '@/types';
import { useSchemaStore, useUIStore } from '@/stores/useStore';
import api from '@/lib/api';

interface SchemaCanvasProps {
  projectId: number;
  tables: SchemaTable[];
  relationships: SchemaRelationship[];
  onTableEdit: (table: SchemaTable) => void;
  onTableDelete: (tableId: number) => void;
  onColumnAdd: (tableId: number) => void;
  onColumnEdit: (column: SchemaColumn) => void;
  onColumnDelete: (columnId: number) => void;
  onRelationshipCreate: (connection: Connection) => void;
  onRelationshipDelete: (relationshipId: number) => void;
}

const nodeTypes: NodeTypes = {
  tableNode: TableNode as unknown as NodeTypes['tableNode'],
};

const edgeTypes: EdgeTypes = {
  relationship: RelationshipEdge,
};

function SchemaCanvasInner({
  projectId,
  tables,
  relationships,
  onTableEdit,
  onTableDelete,
  onColumnAdd,
  onColumnEdit,
  onColumnDelete,
  onRelationshipCreate,
  onRelationshipDelete,
}: SchemaCanvasProps) {
  const reactFlowWrapper = useRef<HTMLDivElement>(null);
  const { screenToFlowPosition, fitView } = useReactFlow();
  const { updateTable } = useSchemaStore();
  const { openModal } = useUIStore();

  // Convert tables to React Flow nodes
  const initialNodes: Node<TableNodeData>[] = useMemo(() => {
    return tables.map((table) => ({
      id: `table-${table.id}`,
      type: 'tableNode',
      position: table.position || { x: 100, y: 100 },
      data: {
        table,
        onEditTable: onTableEdit,
        onDeleteTable: onTableDelete,
        onAddColumn: onColumnAdd,
        onEditColumn: onColumnEdit,
        onDeleteColumn: onColumnDelete,
      },
    }));
  }, [tables, onTableEdit, onTableDelete, onColumnAdd, onColumnEdit, onColumnDelete]);

  // Convert relationships to React Flow edges
  const initialEdges: Edge[] = useMemo(() => {
    return relationships.map((rel) => {
      return {
        id: `rel-${rel.id}`,
        source: `table-${rel.from_table_id}`,
        target: `table-${rel.to_table_id}`,
        sourceHandle: `${rel.from_column_id}-source`,
        targetHandle: `${rel.to_column_id}-target`,
        type: 'relationship',
        animated: false,
        data: {
          type: rel.type,
          onDelete: () => onRelationshipDelete(rel.id),
        },
      };
    });
  }, [relationships, onRelationshipDelete]);

  const [nodes, setNodes, onNodesChange] = useNodesState(initialNodes);
  const [edges, setEdges, onEdgesChange] = useEdgesState(initialEdges);

  // Update nodes when tables change
  useEffect(() => {
    setNodes(initialNodes);
  }, [initialNodes, setNodes]);

  // Update edges when relationships change
  useEffect(() => {
    setEdges(initialEdges);
  }, [initialEdges, setEdges]);

  // Handle connection (create relationship)
  const onConnect = useCallback(
    (connection: Connection) => {
      onRelationshipCreate(connection);
    },
    [onRelationshipCreate]
  );

  // Handle node position change
  const onNodeDragStop = useCallback(
    async (_: React.MouseEvent, node: Node) => {
      const tableId = parseInt(node.id.replace('table-', ''));
      const position = { x: node.position.x, y: node.position.y };
      
      // Update local state
      updateTable(tableId, { position });
      
      // Update server
      try {
        await api.updateTable(tableId, { position });
      } catch (error) {
        console.error('Failed to save position:', error);
      }
    },
    [updateTable]
  );

  // Handle drop for new tables
  const onDragOver = useCallback((event: React.DragEvent) => {
    event.preventDefault();
    event.dataTransfer.dropEffect = 'move';
  }, []);

  const onDrop = useCallback(
    (event: React.DragEvent) => {
      event.preventDefault();

      const type = event.dataTransfer.getData('application/reactflow');
      if (!type) return;

      const position = screenToFlowPosition({
        x: event.clientX,
        y: event.clientY,
      });

      if (type === 'newTable') {
        openModal('createTable', { position, projectId });
      }
    },
    [screenToFlowPosition, openModal, projectId]
  );

  // Fit view on initial load
  useEffect(() => {
    if (nodes.length > 0) {
      setTimeout(() => fitView({ padding: 0.2 }), 100);
    }
  }, []);

  return (
    <div ref={reactFlowWrapper} className="w-full h-full">
      <ReactFlow
        nodes={nodes}
        edges={edges}
        onNodesChange={onNodesChange}
        onEdgesChange={onEdgesChange}
        onConnect={onConnect}
        onNodeDragStop={onNodeDragStop}
        onDragOver={onDragOver}
        onDrop={onDrop}
        nodeTypes={nodeTypes}
        edgeTypes={edgeTypes}
        fitView
        snapToGrid
        snapGrid={[15, 15]}
        connectionLineStyle={{ stroke: '#3B82F6', strokeWidth: 2 }}
        defaultEdgeOptions={{
          type: 'relationship',
          animated: false,
        }}
        minZoom={0.1}
        maxZoom={2}
        deleteKeyCode={['Backspace', 'Delete']}
        className="bg-slate-900"
      >
        <Background
          variant={BackgroundVariant.Dots}
          gap={20}
          size={1}
          color="#334155"
        />
        <Controls
          showInteractive={false}
          className="!bg-slate-800 !border-slate-700 !shadow-xl"
        />
        <MiniMap
          nodeStrokeColor={(n) => {
            const table = tables.find((t) => `table-${t.id}` === n.id);
            return table?.color || '#3B82F6';
          }}
          nodeColor={(n) => {
            const table = tables.find((t) => `table-${t.id}` === n.id);
            return table?.color || '#3B82F6';
          }}
          maskColor="rgba(15, 23, 42, 0.8)"
          className="!bg-slate-800 !border-slate-700"
        />
      </ReactFlow>
    </div>
  );
}

export default function SchemaCanvas(props: SchemaCanvasProps) {
  return (
    <ReactFlowProvider>
      <SchemaCanvasInner {...props} />
    </ReactFlowProvider>
  );
}
