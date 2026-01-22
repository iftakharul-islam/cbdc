import React from 'react';
import {
  BaseEdge,
  EdgeLabelRenderer,
  getBezierPath,
  type EdgeProps,
} from '@xyflow/react';
import { XMarkIcon } from '@heroicons/react/24/outline';
import type { RelationshipType } from '@/types';

interface RelationshipEdgeData {
  type: RelationshipType;
  onDelete?: () => void;
}

export default function RelationshipEdge({
  id,
  sourceX,
  sourceY,
  targetX,
  targetY,
  sourcePosition,
  targetPosition,
  data,
  selected,
}: EdgeProps<RelationshipEdgeData>) {
  const [edgePath, labelX, labelY] = getBezierPath({
    sourceX,
    sourceY,
    sourcePosition,
    targetX,
    targetY,
    targetPosition,
  });

  const getEdgeColor = (type: RelationshipType): string => {
    switch (type) {
      case 'one-to-one':
        return '#8B5CF6'; // Purple
      case 'one-to-many':
        return '#3B82F6'; // Blue
      case 'many-to-many':
        return '#10B981'; // Green
      default:
        return '#64748B'; // Slate
    }
  };

  const getRelationshipSymbol = (type: RelationshipType): { source: string; target: string } => {
    switch (type) {
      case 'one-to-one':
        return { source: '1', target: '1' };
      case 'one-to-many':
        return { source: '1', target: '∞' };
      case 'many-to-many':
        return { source: '∞', target: '∞' };
      default:
        return { source: '', target: '' };
    }
  };

  const color = getEdgeColor(data?.type || 'one-to-many');
  const symbols = getRelationshipSymbol(data?.type || 'one-to-many');

  return (
    <>
      <BaseEdge
        id={id}
        path={edgePath}
        style={{
          stroke: color,
          strokeWidth: selected ? 3 : 2,
          strokeDasharray: data?.type === 'many-to-many' ? '5,5' : undefined,
        }}
        markerEnd={`url(#arrow-${data?.type || 'one-to-many'})`}
      />

      <EdgeLabelRenderer>
        {/* Source symbol */}
        <div
          style={{
            position: 'absolute',
            transform: `translate(-50%, -50%) translate(${sourceX + 20}px, ${sourceY}px)`,
            pointerEvents: 'none',
          }}
          className="text-xs font-bold"
        >
          <span
            className="px-1.5 py-0.5 rounded bg-slate-800 border border-slate-600"
            style={{ color }}
          >
            {symbols.source}
          </span>
        </div>

        {/* Target symbol */}
        <div
          style={{
            position: 'absolute',
            transform: `translate(-50%, -50%) translate(${targetX - 20}px, ${targetY}px)`,
            pointerEvents: 'none',
          }}
          className="text-xs font-bold"
        >
          <span
            className="px-1.5 py-0.5 rounded bg-slate-800 border border-slate-600"
            style={{ color }}
          >
            {symbols.target}
          </span>
        </div>

        {/* Delete button (visible on hover/select) */}
        {selected && data?.onDelete && (
          <div
            style={{
              position: 'absolute',
              transform: `translate(-50%, -50%) translate(${labelX}px, ${labelY}px)`,
              pointerEvents: 'all',
            }}
          >
            <button
              onClick={data.onDelete}
              className="p-1 bg-red-500 hover:bg-red-600 rounded-full shadow-lg transition-colors"
            >
              <XMarkIcon className="w-4 h-4 text-white" />
            </button>
          </div>
        )}
      </EdgeLabelRenderer>

      {/* SVG Definitions for markers */}
      <svg style={{ position: 'absolute', top: 0, left: 0, width: 0, height: 0 }}>
        <defs>
          <marker
            id="arrow-one-to-one"
            viewBox="0 0 10 10"
            refX="8"
            refY="5"
            markerWidth="6"
            markerHeight="6"
            orient="auto"
          >
            <path d="M 0 0 L 10 5 L 0 10 z" fill="#8B5CF6" />
          </marker>
          <marker
            id="arrow-one-to-many"
            viewBox="0 0 10 10"
            refX="8"
            refY="5"
            markerWidth="6"
            markerHeight="6"
            orient="auto"
          >
            <path d="M 0 0 L 10 5 L 0 10 z" fill="#3B82F6" />
          </marker>
          <marker
            id="arrow-many-to-many"
            viewBox="0 0 10 10"
            refX="8"
            refY="5"
            markerWidth="6"
            markerHeight="6"
            orient="auto"
          >
            <path d="M 0 0 L 10 5 L 0 10 z" fill="#10B981" />
          </marker>
        </defs>
      </svg>
    </>
  );
}
