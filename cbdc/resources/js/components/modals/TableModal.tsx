import React, { useState, useEffect } from 'react';
import Modal from '@/components/ui/Modal';
import Input from '@/components/ui/Input';
import Button from '@/components/ui/Button';
import type { SchemaTable, Position } from '@/types';
import api from '@/lib/api';
import toast from 'react-hot-toast';

interface TableModalProps {
  isOpen: boolean;
  onClose: () => void;
  projectId: number;
  table?: SchemaTable | null;
  position?: Position;
  onSuccess: (table: SchemaTable) => void;
}

const TABLE_COLORS = [
  { value: '#3B82F6', label: 'Blue' },
  { value: '#10B981', label: 'Green' },
  { value: '#F59E0B', label: 'Amber' },
  { value: '#EF4444', label: 'Red' },
  { value: '#8B5CF6', label: 'Purple' },
  { value: '#EC4899', label: 'Pink' },
  { value: '#06B6D4', label: 'Cyan' },
  { value: '#F97316', label: 'Orange' },
];

export default function TableModal({
  isOpen,
  onClose,
  projectId,
  table,
  position,
  onSuccess,
}: TableModalProps) {
  const [name, setName] = useState('');
  const [comment, setComment] = useState('');
  const [color, setColor] = useState('#3B82F6');
  const [isLoading, setIsLoading] = useState(false);
  const [error, setError] = useState('');

  const isEdit = !!table;

  useEffect(() => {
    if (table) {
      setName(table.name);
      setComment(table.comment || '');
      setColor(table.color || '#3B82F6');
    } else {
      setName('');
      setComment('');
      setColor('#3B82F6');
    }
    setError('');
  }, [table, isOpen]);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setError('');

    if (!name.trim()) {
      setError('Table name is required');
      return;
    }

    if (!/^[a-zA-Z_][a-zA-Z0-9_]*$/.test(name)) {
      setError('Table name must start with a letter or underscore and contain only letters, numbers, and underscores');
      return;
    }

    setIsLoading(true);

    try {
      let result: SchemaTable;

      if (isEdit && table) {
        result = await api.updateTable(table.id, {
          name,
          comment: comment || null,
          color,
        });
        toast.success('Table updated successfully');
      } else {
        result = await api.createTable({
          project_id: projectId,
          name,
          comment: comment || undefined,
          position: position || { x: 100, y: 100 },
          color,
        });
        toast.success('Table created successfully');
      }

      onSuccess(result);
      onClose();
    } catch (err: unknown) {
      const error = err as { response?: { data?: { message?: string } } };
      setError(error.response?.data?.message || 'Failed to save table');
    } finally {
      setIsLoading(false);
    }
  };

  return (
    <Modal
      isOpen={isOpen}
      onClose={onClose}
      title={isEdit ? 'Edit Table' : 'Create Table'}
      description={isEdit ? 'Modify the table properties' : 'Add a new table to your schema'}
    >
      <form onSubmit={handleSubmit} className="space-y-4">
        <Input
          label="Table Name"
          value={name}
          onChange={(e) => setName(e.target.value)}
          placeholder="users"
          error={error}
          autoFocus
        />

        <Input
          label="Comment (optional)"
          value={comment}
          onChange={(e) => setComment(e.target.value)}
          placeholder="Stores user information"
        />

        <div className="space-y-2">
          <label className="block text-sm font-medium text-slate-300">Color</label>
          <div className="flex flex-wrap gap-2">
            {TABLE_COLORS.map((c) => (
              <button
                key={c.value}
                type="button"
                onClick={() => setColor(c.value)}
                className={`w-8 h-8 rounded-full border-2 transition-all ${
                  color === c.value
                    ? 'border-white scale-110'
                    : 'border-transparent hover:scale-105'
                }`}
                style={{ backgroundColor: c.value }}
                title={c.label}
              />
            ))}
          </div>
        </div>

        <div className="flex justify-end gap-3 pt-4 border-t border-slate-700">
          <Button type="button" variant="ghost" onClick={onClose}>
            Cancel
          </Button>
          <Button type="submit" isLoading={isLoading}>
            {isEdit ? 'Update Table' : 'Create Table'}
          </Button>
        </div>
      </form>
    </Modal>
  );
}
