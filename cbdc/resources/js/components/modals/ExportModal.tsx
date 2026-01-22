import React, { useState, useEffect } from 'react';
import Modal from '@/components/ui/Modal';
import Button from '@/components/ui/Button';
import Select from '@/components/ui/Select';
import { 
  ArrowDownTrayIcon, 
  ClipboardIcon,
  CheckIcon 
} from '@heroicons/react/24/outline';
import api from '@/lib/api';
import toast from 'react-hot-toast';
import { saveAs } from 'file-saver';

interface ExportModalProps {
  isOpen: boolean;
  onClose: () => void;
  projectId: number;
  projectName: string;
}

type ExportFormat = 'sql' | 'json' | 'csv' | 'laravel';

const EXPORT_FORMATS = [
  { value: 'sql', label: 'SQL (CREATE TABLE statements)' },
  { value: 'json', label: 'JSON Schema' },
  { value: 'csv', label: 'CSV (Table structure)' },
  { value: 'laravel', label: 'Laravel Migrations' },
];

export default function ExportModal({
  isOpen,
  onClose,
  projectId,
  projectName,
}: ExportModalProps) {
  const [format, setFormat] = useState<ExportFormat>('sql');
  const [isLoading, setIsLoading] = useState(false);
  const [preview, setPreview] = useState<string>('');
  const [copied, setCopied] = useState(false);

  useEffect(() => {
    if (isOpen) {
      loadPreview();
    }
  }, [isOpen, format]);

  const loadPreview = async () => {
    setIsLoading(true);
    try {
      let content: string;
      
      switch (format) {
        case 'sql':
          const sqlResult = await api.previewSql(projectId);
          content = sqlResult.sql;
          break;
        case 'json':
          const jsonResult = await api.exportJson(projectId);
          content = JSON.stringify(jsonResult, null, 2);
          break;
        case 'csv':
          content = await api.exportCsv(projectId);
          break;
        case 'laravel':
          const laravelResult = await api.previewLaravelMigration(projectId);
          content = laravelResult.migrations;
          break;
        default:
          content = '';
      }
      
      setPreview(content);
    } catch (error) {
      toast.error('Failed to generate preview');
      setPreview('');
    } finally {
      setIsLoading(false);
    }
  };

  const handleDownload = async () => {
    const filename = `${projectName.toLowerCase().replace(/\s+/g, '_')}`;
    const extensions: Record<ExportFormat, string> = {
      sql: '.sql',
      json: '.json',
      csv: '.csv',
      laravel: '_migrations.php',
    };
    
    const blob = new Blob([preview], { type: 'text/plain;charset=utf-8' });
    saveAs(blob, filename + extensions[format]);
    toast.success('File downloaded successfully');
  };

  const handleCopy = async () => {
    await navigator.clipboard.writeText(preview);
    setCopied(true);
    toast.success('Copied to clipboard');
    setTimeout(() => setCopied(false), 2000);
  };

  return (
    <Modal
      isOpen={isOpen}
      onClose={onClose}
      title="Export Schema"
      description="Export your database schema in various formats"
      size="2xl"
    >
      <div className="space-y-4">
        <Select
          label="Export Format"
          value={format}
          onChange={(e) => setFormat(e.target.value as ExportFormat)}
          options={EXPORT_FORMATS}
        />

        <div className="relative">
          <div className="flex items-center justify-between mb-2">
            <label className="text-sm font-medium text-slate-300">Preview</label>
            <div className="flex gap-2">
              <Button
                size="sm"
                variant="ghost"
                onClick={handleCopy}
                leftIcon={copied ? <CheckIcon className="w-4 h-4" /> : <ClipboardIcon className="w-4 h-4" />}
              >
                {copied ? 'Copied!' : 'Copy'}
              </Button>
            </div>
          </div>
          
          <div className="relative">
            {isLoading && (
              <div className="absolute inset-0 bg-slate-900/50 flex items-center justify-center z-10 rounded-lg">
                <div className="animate-spin h-8 w-8 border-4 border-primary-500 border-t-transparent rounded-full" />
              </div>
            )}
            <pre className="w-full h-80 overflow-auto p-4 bg-slate-900 border border-slate-700 rounded-lg text-sm font-mono text-slate-300 whitespace-pre-wrap">
              {preview || 'Loading...'}
            </pre>
          </div>
        </div>

        <div className="flex justify-end gap-3 pt-4 border-t border-slate-700">
          <Button variant="ghost" onClick={onClose}>
            Cancel
          </Button>
          <Button
            onClick={handleDownload}
            leftIcon={<ArrowDownTrayIcon className="w-4 h-4" />}
            disabled={!preview}
          >
            Download
          </Button>
        </div>
      </div>
    </Modal>
  );
}
