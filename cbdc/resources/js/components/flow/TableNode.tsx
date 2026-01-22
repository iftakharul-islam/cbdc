import React, { memo } from 'react';
import { Handle, Position, NodeProps } from '@xyflow/react';
import { 
  KeyIcon, 
  LinkIcon, 
  PencilIcon, 
  TrashIcon, 
  PlusIcon,
  ChevronDownIcon,
  ChevronUpIcon 
} from '@heroicons/react/24/outline';
import type { TableNodeData, SchemaColumn } from '@/types';
import { clsx } from 'clsx';

const TableNode = memo(({ data, selected }: NodeProps<TableNodeData>) => {
  const { table, onEditTable, onDeleteTable, onAddColumn, onEditColumn, onDeleteColumn } = data;
  const [collapsed, setCollapsed] = React.useState(false);

  const getTypeColor = (type: string): string => {
    const typeColors: Record<string, string> = {
      int: 'text-blue-400',
      integer: 'text-blue-400',
      bigint: 'text-blue-400',
      smallint: 'text-blue-400',
      tinyint: 'text-blue-400',
      varchar: 'text-green-400',
      char: 'text-green-400',
      text: 'text-green-400',
      boolean: 'text-purple-400',
      date: 'text-yellow-400',
      datetime: 'text-yellow-400',
      timestamp: 'text-yellow-400',
      decimal: 'text-orange-400',
      float: 'text-orange-400',
      double: 'text-orange-400',
      json: 'text-pink-400',
      uuid: 'text-cyan-400',
    };
    return typeColors[type.toLowerCase()] || 'text-slate-400';
  };

  const formatType = (column: SchemaColumn): string => {
    let type = column.type;
    if (column.length) {
      type += `(${column.length})`;
    }
    return type;
  };

  return (
    <div
      className={clsx(
        'min-w-[280px] rounded-lg overflow-hidden shadow-xl transition-all duration-200',
        'border-2',
        selected ? 'border-primary-500 ring-2 ring-primary-500/30' : 'border-slate-600'
      )}
    >
      {/* Table Header */}
      <div
        className="px-3 py-2 flex items-center justify-between cursor-move"
        style={{ backgroundColor: table.color || '#3B82F6' }}
      >
        <div className="flex items-center gap-2">
          <span className="font-semibold text-white text-sm truncate max-w-[150px]">
            {table.name}
          </span>
          <span className="text-xs text-white/70">
            ({table.columns.length})
          </span>
        </div>
        <div className="flex items-center gap-1">
          <button
            onClick={(e) => {
              e.stopPropagation();
              setCollapsed(!collapsed);
            }}
            className="p-1 hover:bg-white/20 rounded transition-colors"
          >
            {collapsed ? (
              <ChevronDownIcon className="w-4 h-4 text-white" />
            ) : (
              <ChevronUpIcon className="w-4 h-4 text-white" />
            )}
          </button>
          <button
            onClick={(e) => {
              e.stopPropagation();
              onEditTable(table);
            }}
            className="p-1 hover:bg-white/20 rounded transition-colors"
          >
            <PencilIcon className="w-4 h-4 text-white" />
          </button>
          <button
            onClick={(e) => {
              e.stopPropagation();
              onDeleteTable(table.id);
            }}
            className="p-1 hover:bg-red-500/50 rounded transition-colors"
          >
            <TrashIcon className="w-4 h-4 text-white" />
          </button>
        </div>
      </div>

      {/* Columns */}
      {!collapsed && (
        <div className="bg-slate-800">
          {table.columns.length === 0 ? (
            <div className="px-3 py-4 text-center text-slate-500 text-sm">
              No columns defined
            </div>
          ) : (
            <div className="divide-y divide-slate-700">
              {table.columns.map((column) => (
                <div
                  key={column.id}
                  className="relative px-3 py-2 hover:bg-slate-700/50 group transition-colors"
                >
                  {/* Source handle for this column */}
                  <Handle
                    type="source"
                    position={Position.Right}
                    id={`${column.id}-source`}
                    className="!w-3 !h-3 !bg-primary-500 !border-2 !border-slate-800 opacity-0 group-hover:opacity-100 transition-opacity"
                    style={{ right: -6 }}
                  />
                  
                  {/* Target handle for this column */}
                  <Handle
                    type="target"
                    position={Position.Left}
                    id={`${column.id}-target`}
                    className="!w-3 !h-3 !bg-green-500 !border-2 !border-slate-800 opacity-0 group-hover:opacity-100 transition-opacity"
                    style={{ left: -6 }}
                  />

                  <div className="flex items-center justify-between gap-2">
                    <div className="flex items-center gap-2 min-w-0 flex-1">
                      {/* Column indicators */}
                      <div className="flex items-center gap-1 flex-shrink-0">
                        {column.is_primary_key && (
                          <KeyIcon className="w-3.5 h-3.5 text-amber-500" title="Primary Key" />
                        )}
                        {column.is_unique && !column.is_primary_key && (
                          <LinkIcon className="w-3.5 h-3.5 text-purple-500" title="Unique" />
                        )}
                      </div>
                      
                      {/* Column name */}
                      <span
                        className={clsx(
                          'text-sm truncate',
                          column.is_primary_key ? 'font-semibold text-white' : 'text-slate-300'
                        )}
                      >
                        {column.name}
                      </span>
                    </div>

                    {/* Column type */}
                    <div className="flex items-center gap-2 flex-shrink-0">
                      <span className={clsx('text-xs font-mono', getTypeColor(column.type))}>
                        {formatType(column)}
                      </span>
                      
                      {/* Nullable indicator */}
                      {column.nullable && (
                        <span className="text-xs text-slate-500">null</span>
                      )}

                      {/* Actions (visible on hover) */}
                      <div className="flex items-center gap-1 opacity-0 group-hover:opacity-100 transition-opacity">
                        <button
                          onClick={(e) => {
                            e.stopPropagation();
                            onEditColumn(column);
                          }}
                          className="p-1 hover:bg-slate-600 rounded"
                        >
                          <PencilIcon className="w-3 h-3 text-slate-400" />
                        </button>
                        <button
                          onClick={(e) => {
                            e.stopPropagation();
                            onDeleteColumn(column.id);
                          }}
                          className="p-1 hover:bg-red-500/30 rounded"
                        >
                          <TrashIcon className="w-3 h-3 text-slate-400" />
                        </button>
                      </div>
                    </div>
                  </div>
                </div>
              ))}
            </div>
          )}

          {/* Add Column Button */}
          <button
            onClick={(e) => {
              e.stopPropagation();
              onAddColumn(table.id);
            }}
            className="w-full px-3 py-2 flex items-center justify-center gap-2 text-sm text-slate-400 hover:text-white hover:bg-slate-700 transition-colors border-t border-slate-700"
          >
            <PlusIcon className="w-4 h-4" />
            Add Column
          </button>
        </div>
      )}
    </div>
  );
});

TableNode.displayName = 'TableNode';

export default TableNode;
