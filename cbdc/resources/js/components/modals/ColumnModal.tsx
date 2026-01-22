import React, { useState, useEffect } from 'react';
import Modal from '@/components/ui/Modal';
import Input from '@/components/ui/Input';
import Select from '@/components/ui/Select';
import Button from '@/components/ui/Button';
import Checkbox from '@/components/ui/Checkbox';
import type { SchemaColumn } from '@/types';
import api from '@/lib/api';
import toast from 'react-hot-toast';

interface ColumnModalProps {
  isOpen: boolean;
  onClose: () => void;
  tableId: number;
  column?: SchemaColumn | null;
  onSuccess: (column: SchemaColumn) => void;
}

const COLUMN_TYPES = [
  { value: 'bigint', label: 'BIGINT' },
  { value: 'int', label: 'INT' },
  { value: 'smallint', label: 'SMALLINT' },
  { value: 'tinyint', label: 'TINYINT' },
  { value: 'decimal', label: 'DECIMAL' },
  { value: 'float', label: 'FLOAT' },
  { value: 'double', label: 'DOUBLE' },
  { value: 'varchar', label: 'VARCHAR' },
  { value: 'char', label: 'CHAR' },
  { value: 'text', label: 'TEXT' },
  { value: 'mediumtext', label: 'MEDIUMTEXT' },
  { value: 'longtext', label: 'LONGTEXT' },
  { value: 'boolean', label: 'BOOLEAN' },
  { value: 'date', label: 'DATE' },
  { value: 'datetime', label: 'DATETIME' },
  { value: 'timestamp', label: 'TIMESTAMP' },
  { value: 'time', label: 'TIME' },
  { value: 'year', label: 'YEAR' },
  { value: 'json', label: 'JSON' },
  { value: 'uuid', label: 'UUID' },
  { value: 'binary', label: 'BINARY' },
  { value: 'blob', label: 'BLOB' },
  { value: 'enum', label: 'ENUM' },
];

const TYPES_WITH_LENGTH = ['varchar', 'char', 'decimal', 'float', 'double', 'binary'];

export default function ColumnModal({
  isOpen,
  onClose,
  tableId,
  column,
  onSuccess,
}: ColumnModalProps) {
  const [name, setName] = useState('');
  const [type, setType] = useState('varchar');
  const [length, setLength] = useState('255');
  const [nullable, setNullable] = useState(true);
  const [defaultValue, setDefaultValue] = useState('');
  const [isPrimaryKey, setIsPrimaryKey] = useState(false);
  const [isUnique, setIsUnique] = useState(false);
  const [isAutoIncrement, setIsAutoIncrement] = useState(false);
  const [isUnsigned, setIsUnsigned] = useState(false);
  const [comment, setComment] = useState('');
  const [isLoading, setIsLoading] = useState(false);
  const [error, setError] = useState('');

  const isEdit = !!column;

  useEffect(() => {
    if (column) {
      setName(column.name);
      setType(column.type);
      setLength(column.length || '');
      setNullable(column.nullable);
      setDefaultValue(column.default_value || '');
      setIsPrimaryKey(column.is_primary_key);
      setIsUnique(column.is_unique);
      setIsAutoIncrement(column.is_auto_increment);
      setIsUnsigned(column.is_unsigned);
      setComment(column.comment || '');
    } else {
      setName('');
      setType('varchar');
      setLength('255');
      setNullable(true);
      setDefaultValue('');
      setIsPrimaryKey(false);
      setIsUnique(false);
      setIsAutoIncrement(false);
      setIsUnsigned(false);
      setComment('');
    }
    setError('');
  }, [column, isOpen]);

  // Auto-adjust settings based on type
  useEffect(() => {
    if (type === 'bigint' || type === 'int') {
      if (!TYPES_WITH_LENGTH.includes(type)) {
        setLength('');
      }
    } else if (type === 'varchar') {
      if (!length) setLength('255');
    } else if (type === 'decimal') {
      if (!length) setLength('10,2');
    }
  }, [type]);

  // Primary key should not be nullable
  useEffect(() => {
    if (isPrimaryKey) {
      setNullable(false);
    }
  }, [isPrimaryKey]);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setError('');

    if (!name.trim()) {
      setError('Column name is required');
      return;
    }

    if (!/^[a-zA-Z_][a-zA-Z0-9_]*$/.test(name)) {
      setError('Column name must start with a letter or underscore');
      return;
    }

    setIsLoading(true);

    try {
      const data = {
        schema_table_id: tableId,
        name,
        type,
        length: TYPES_WITH_LENGTH.includes(type) ? length : null,
        nullable,
        default_value: defaultValue || null,
        is_primary_key: isPrimaryKey,
        is_unique: isUnique,
        is_auto_increment: isAutoIncrement,
        is_unsigned: isUnsigned,
        comment: comment || null,
      };

      let result: SchemaColumn;

      if (isEdit && column) {
        result = await api.updateColumn(column.id, data);
        toast.success('Column updated successfully');
      } else {
        result = await api.createColumn(data);
        toast.success('Column created successfully');
      }

      onSuccess(result);
      onClose();
    } catch (err: unknown) {
      const error = err as { response?: { data?: { message?: string } } };
      setError(error.response?.data?.message || 'Failed to save column');
    } finally {
      setIsLoading(false);
    }
  };

  const showLengthInput = TYPES_WITH_LENGTH.includes(type);
  const showUnsigned = ['int', 'bigint', 'smallint', 'tinyint', 'mediumint'].includes(type);

  return (
    <Modal
      isOpen={isOpen}
      onClose={onClose}
      title={isEdit ? 'Edit Column' : 'Add Column'}
      description={isEdit ? 'Modify the column properties' : 'Add a new column to the table'}
      size="lg"
    >
      <form onSubmit={handleSubmit} className="space-y-4">
        <div className="grid grid-cols-2 gap-4">
          <Input
            label="Column Name"
            value={name}
            onChange={(e) => setName(e.target.value)}
            placeholder="column_name"
            error={error}
            autoFocus
          />

          <Select
            label="Data Type"
            value={type}
            onChange={(e) => setType(e.target.value)}
            options={COLUMN_TYPES}
          />
        </div>

        {showLengthInput && (
          <Input
            label="Length / Precision"
            value={length}
            onChange={(e) => setLength(e.target.value)}
            placeholder={type === 'decimal' ? '10,2' : '255'}
            helperText={type === 'decimal' ? 'Format: precision,scale (e.g., 10,2)' : undefined}
          />
        )}

        <Input
          label="Default Value (optional)"
          value={defaultValue}
          onChange={(e) => setDefaultValue(e.target.value)}
          placeholder="NULL, CURRENT_TIMESTAMP, or a value"
        />

        <Input
          label="Comment (optional)"
          value={comment}
          onChange={(e) => setComment(e.target.value)}
          placeholder="Description of this column"
        />

        <div className="grid grid-cols-2 gap-4 pt-2">
          <Checkbox
            label="Primary Key"
            checked={isPrimaryKey}
            onChange={(e) => setIsPrimaryKey(e.target.checked)}
          />
          <Checkbox
            label="Auto Increment"
            checked={isAutoIncrement}
            onChange={(e) => setIsAutoIncrement(e.target.checked)}
          />
          <Checkbox
            label="Nullable"
            checked={nullable}
            onChange={(e) => setNullable(e.target.checked)}
            disabled={isPrimaryKey}
          />
          <Checkbox
            label="Unique"
            checked={isUnique}
            onChange={(e) => setIsUnique(e.target.checked)}
          />
          {showUnsigned && (
            <Checkbox
              label="Unsigned"
              checked={isUnsigned}
              onChange={(e) => setIsUnsigned(e.target.checked)}
            />
          )}
        </div>

        <div className="flex justify-end gap-3 pt-4 border-t border-slate-700">
          <Button type="button" variant="ghost" onClick={onClose}>
            Cancel
          </Button>
          <Button type="submit" isLoading={isLoading}>
            {isEdit ? 'Update Column' : 'Add Column'}
          </Button>
        </div>
      </form>
    </Modal>
  );
}
