import React, { useState, useCallback } from 'react';
import { useDropzone } from 'react-dropzone';
import Modal from '@/components/ui/Modal';
import Button from '@/components/ui/Button';
import { CloudArrowUpIcon, DocumentTextIcon } from '@heroicons/react/24/outline';
import api from '@/lib/api';
import toast from 'react-hot-toast';

interface ImportModalProps {
  isOpen: boolean;
  onClose: () => void;
  projectId: number;
  onSuccess: () => void;
}

type ImportTab = 'sql' | 'csv';

export default function ImportModal({
  isOpen,
  onClose,
  projectId,
  onSuccess,
}: ImportModalProps) {
  const [activeTab, setActiveTab] = useState<ImportTab>('sql');
  const [sqlContent, setSqlContent] = useState('');
  const [csvFile, setCsvFile] = useState<File | null>(null);
  const [tableName, setTableName] = useState('');
  const [isLoading, setIsLoading] = useState(false);
  const [preview, setPreview] = useState<string | null>(null);

  const onDrop = useCallback((acceptedFiles: File[]) => {
    const file = acceptedFiles[0];
    if (file) {
      if (activeTab === 'sql') {
        const reader = new FileReader();
        reader.onload = () => {
          setSqlContent(reader.result as string);
        };
        reader.readAsText(file);
      } else {
        setCsvFile(file);
        setTableName(file.name.replace(/\.[^/.]+$/, '').replace(/[^a-zA-Z0-9_]/g, '_'));
      }
    }
  }, [activeTab]);

  const { getRootProps, getInputProps, isDragActive } = useDropzone({
    onDrop,
    accept: activeTab === 'sql' 
      ? { 'text/plain': ['.sql'] }
      : { 'text/csv': ['.csv'], 'text/plain': ['.txt'] },
    maxFiles: 1,
  });

  const handleImportSql = async () => {
    if (!sqlContent.trim()) {
      toast.error('Please enter or upload SQL content');
      return;
    }

    setIsLoading(true);
    try {
      const result = await api.importSql(projectId, sqlContent);
      toast.success(`Imported ${result.stats.tables_created} tables and ${result.stats.relationships_created} relationships`);
      onSuccess();
      onClose();
      setSqlContent('');
    } catch (err: unknown) {
      const error = err as { response?: { data?: { message?: string } } };
      toast.error(error.response?.data?.message || 'Failed to import SQL');
    } finally {
      setIsLoading(false);
    }
  };

  const handleImportCsv = async () => {
    if (!csvFile) {
      toast.error('Please select a CSV file');
      return;
    }

    setIsLoading(true);
    try {
      const result = await api.importCsv(projectId, csvFile, tableName || undefined);
      toast.success(`Created table "${result.table.name}" with ${result.table.columns.length} columns`);
      onSuccess();
      onClose();
      setCsvFile(null);
      setTableName('');
    } catch (err: unknown) {
      const error = err as { response?: { data?: { message?: string } } };
      toast.error(error.response?.data?.message || 'Failed to import CSV');
    } finally {
      setIsLoading(false);
    }
  };

  const handlePreviewSql = async () => {
    if (!sqlContent.trim()) return;

    setIsLoading(true);
    try {
      const result = await api.parseSql(sqlContent);
      setPreview(JSON.stringify(result.tables, null, 2));
    } catch (err: unknown) {
      const error = err as { response?: { data?: { message?: string } } };
      toast.error(error.response?.data?.message || 'Failed to parse SQL');
    } finally {
      setIsLoading(false);
    }
  };

  const handlePreviewCsv = async () => {
    if (!csvFile) return;

    setIsLoading(true);
    try {
      const result = await api.parseCsv(csvFile, tableName || undefined);
      setPreview(JSON.stringify(result, null, 2));
    } catch (err: unknown) {
      const error = err as { response?: { data?: { message?: string } } };
      toast.error(error.response?.data?.message || 'Failed to parse CSV');
    } finally {
      setIsLoading(false);
    }
  };

  return (
    <Modal
      isOpen={isOpen}
      onClose={onClose}
      title="Import Schema"
      description="Import your database schema from SQL or CSV"
      size="xl"
    >
      {/* Tabs */}
      <div className="flex gap-2 mb-4 border-b border-slate-700 pb-4">
        <button
          onClick={() => {
            setActiveTab('sql');
            setPreview(null);
          }}
          className={`px-4 py-2 rounded-lg font-medium transition-colors ${
            activeTab === 'sql'
              ? 'bg-primary-600 text-white'
              : 'bg-slate-700 text-slate-300 hover:bg-slate-600'
          }`}
        >
          SQL Import
        </button>
        <button
          onClick={() => {
            setActiveTab('csv');
            setPreview(null);
          }}
          className={`px-4 py-2 rounded-lg font-medium transition-colors ${
            activeTab === 'csv'
              ? 'bg-primary-600 text-white'
              : 'bg-slate-700 text-slate-300 hover:bg-slate-600'
          }`}
        >
          CSV Import
        </button>
      </div>

      {activeTab === 'sql' && (
        <div className="space-y-4">
          {/* SQL Input */}
          <div
            {...getRootProps()}
            className={`border-2 border-dashed rounded-lg p-6 text-center cursor-pointer transition-colors ${
              isDragActive
                ? 'border-primary-500 bg-primary-500/10'
                : 'border-slate-600 hover:border-slate-500'
            }`}
          >
            <input {...getInputProps()} />
            <CloudArrowUpIcon className="w-10 h-10 mx-auto text-slate-400 mb-2" />
            <p className="text-slate-300">
              {isDragActive
                ? 'Drop the SQL file here...'
                : 'Drag & drop a .sql file, or click to select'}
            </p>
          </div>

          <div className="text-center text-slate-500 text-sm">or paste SQL below</div>

          <textarea
            value={sqlContent}
            onChange={(e) => setSqlContent(e.target.value)}
            placeholder={`CREATE TABLE users (\n  id BIGINT PRIMARY KEY AUTO_INCREMENT,\n  name VARCHAR(255) NOT NULL,\n  email VARCHAR(255) UNIQUE\n);`}
            className="w-full h-48 px-3 py-2 bg-slate-900 border border-slate-700 rounded-lg text-white font-mono text-sm placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-primary-500"
          />

          {preview && (
            <div className="bg-slate-900 border border-slate-700 rounded-lg p-4 max-h-40 overflow-auto">
              <h4 className="text-sm font-medium text-slate-300 mb-2">Preview:</h4>
              <pre className="text-xs text-slate-400 font-mono">{preview}</pre>
            </div>
          )}

          <div className="flex justify-end gap-3">
            <Button type="button" variant="ghost" onClick={handlePreviewSql} disabled={!sqlContent}>
              Preview
            </Button>
            <Button type="button" onClick={handleImportSql} isLoading={isLoading}>
              Import SQL
            </Button>
          </div>
        </div>
      )}

      {activeTab === 'csv' && (
        <div className="space-y-4">
          {/* CSV Upload */}
          <div
            {...getRootProps()}
            className={`border-2 border-dashed rounded-lg p-6 text-center cursor-pointer transition-colors ${
              isDragActive
                ? 'border-primary-500 bg-primary-500/10'
                : 'border-slate-600 hover:border-slate-500'
            }`}
          >
            <input {...getInputProps()} />
            {csvFile ? (
              <>
                <DocumentTextIcon className="w-10 h-10 mx-auto text-green-400 mb-2" />
                <p className="text-white font-medium">{csvFile.name}</p>
                <p className="text-slate-400 text-sm">
                  {(csvFile.size / 1024).toFixed(1)} KB
                </p>
              </>
            ) : (
              <>
                <CloudArrowUpIcon className="w-10 h-10 mx-auto text-slate-400 mb-2" />
                <p className="text-slate-300">
                  {isDragActive
                    ? 'Drop the CSV file here...'
                    : 'Drag & drop a .csv file, or click to select'}
                </p>
              </>
            )}
          </div>

          {csvFile && (
            <div>
              <label className="block text-sm font-medium text-slate-300 mb-1">
                Table Name
              </label>
              <input
                type="text"
                value={tableName}
                onChange={(e) => setTableName(e.target.value)}
                placeholder="my_table"
                className="w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-lg text-white placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-primary-500"
              />
            </div>
          )}

          {preview && (
            <div className="bg-slate-900 border border-slate-700 rounded-lg p-4 max-h-40 overflow-auto">
              <h4 className="text-sm font-medium text-slate-300 mb-2">Inferred Schema:</h4>
              <pre className="text-xs text-slate-400 font-mono">{preview}</pre>
            </div>
          )}

          <div className="flex justify-end gap-3">
            <Button type="button" variant="ghost" onClick={handlePreviewCsv} disabled={!csvFile}>
              Preview Schema
            </Button>
            <Button type="button" onClick={handleImportCsv} isLoading={isLoading} disabled={!csvFile}>
              Import CSV
            </Button>
          </div>
        </div>
      )}
    </Modal>
  );
}
