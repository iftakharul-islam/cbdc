import React, { useState, useEffect } from 'react';
import { Link } from 'react-router-dom';
import {
  FolderIcon,
  PlusIcon,
  MagnifyingGlassIcon,
  TrashIcon,
  DocumentDuplicateIcon,
  EllipsisVerticalIcon,
} from '@heroicons/react/24/outline';
import { Menu } from '@headlessui/react';
import { useProjectStore } from '@/stores/useStore';
import Layout from '@/components/Layout';
import Button from '@/components/ui/Button';
import Input from '@/components/ui/Input';
import Select from '@/components/ui/Select';
import Modal from '@/components/ui/Modal';
import toast from 'react-hot-toast';
import type { DatabaseType } from '@/types';

const DATABASE_TYPES = [
  { value: 'mysql', label: 'MySQL' },
  { value: 'postgresql', label: 'PostgreSQL' },
  { value: 'sqlite', label: 'SQLite' },
  { value: 'sqlserver', label: 'SQL Server' },
];

export default function Projects() {
  const { projects, fetchProjects, createProject, deleteProject, duplicateProject, isLoading } = useProjectStore();
  const [search, setSearch] = useState('');
  const [showCreateModal, setShowCreateModal] = useState(false);
  const [showDeleteModal, setShowDeleteModal] = useState(false);
  const [selectedProjectId, setSelectedProjectId] = useState<number | null>(null);

  // Create form state
  const [newName, setNewName] = useState('');
  const [newDescription, setNewDescription] = useState('');
  const [newDbType, setNewDbType] = useState<DatabaseType>('mysql');
  const [isCreating, setIsCreating] = useState(false);

  useEffect(() => {
    fetchProjects();
  }, [fetchProjects]);

  const filteredProjects = projects.filter((p) =>
    p.name.toLowerCase().includes(search.toLowerCase())
  );

  const handleCreate = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!newName.trim()) return;

    setIsCreating(true);
    try {
      const project = await createProject(newName, newDescription, newDbType);
      toast.success('Project created successfully');
      setShowCreateModal(false);
      setNewName('');
      setNewDescription('');
      setNewDbType('mysql');
    } catch (error) {
      toast.error('Failed to create project');
    } finally {
      setIsCreating(false);
    }
  };

  const handleDelete = async () => {
    if (!selectedProjectId) return;

    try {
      await deleteProject(selectedProjectId);
      toast.success('Project deleted successfully');
      setShowDeleteModal(false);
      setSelectedProjectId(null);
    } catch (error) {
      toast.error('Failed to delete project');
    }
  };

  const handleDuplicate = async (id: number) => {
    try {
      await duplicateProject(id);
      toast.success('Project duplicated successfully');
    } catch (error) {
      toast.error('Failed to duplicate project');
    }
  };

  return (
    <Layout>
      <div className="p-6 lg:p-8 max-w-7xl mx-auto">
        {/* Header */}
        <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
          <div>
            <h1 className="text-2xl font-bold text-white">Projects</h1>
            <p className="text-slate-400 mt-1">
              Manage your database schema projects
            </p>
          </div>
          <Button
            onClick={() => setShowCreateModal(true)}
            leftIcon={<PlusIcon className="w-4 h-4" />}
          >
            New Project
          </Button>
        </div>

        {/* Search */}
        <div className="relative mb-6">
          <MagnifyingGlassIcon className="absolute left-3 top-1/2 -translate-y-1/2 w-5 h-5 text-slate-400" />
          <input
            type="text"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Search projects..."
            className="w-full pl-10 pr-4 py-2.5 bg-slate-800 border border-slate-700 rounded-lg text-white placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-primary-500"
          />
        </div>

        {/* Projects Grid */}
        {isLoading ? (
          <div className="flex justify-center py-12">
            <div className="animate-spin h-8 w-8 border-4 border-primary-500 border-t-transparent rounded-full" />
          </div>
        ) : filteredProjects.length === 0 ? (
          <div className="text-center py-12">
            <FolderIcon className="w-16 h-16 text-slate-500 mx-auto mb-4" />
            <p className="text-slate-400 mb-4">
              {search ? 'No projects match your search' : 'No projects yet'}
            </p>
            {!search && (
              <Button onClick={() => setShowCreateModal(true)}>
                Create Your First Project
              </Button>
            )}
          </div>
        ) : (
          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
            {filteredProjects.map((project) => (
              <div
                key={project.id}
                className="card hover:border-slate-600 transition-colors group"
              >
                <Link to={`/projects/${project.id}`} className="block p-6">
                  <div className="flex items-start justify-between mb-4">
                    <div className="w-12 h-12 rounded-lg bg-primary-600/20 flex items-center justify-center">
                      <FolderIcon className="w-6 h-6 text-primary-400" />
                    </div>
                    <Menu as="div" className="relative">
                      <Menu.Button
                        onClick={(e) => e.preventDefault()}
                        className="p-1 rounded hover:bg-slate-700 transition-colors opacity-0 group-hover:opacity-100"
                      >
                        <EllipsisVerticalIcon className="w-5 h-5 text-slate-400" />
                      </Menu.Button>
                      <Menu.Items className="absolute right-0 mt-1 w-48 bg-slate-700 border border-slate-600 rounded-lg shadow-xl py-1 z-10">
                        <Menu.Item>
                          {({ active }) => (
                            <button
                              onClick={(e) => {
                                e.preventDefault();
                                handleDuplicate(project.id);
                              }}
                              className={`${
                                active ? 'bg-slate-600' : ''
                              } flex items-center gap-2 w-full px-4 py-2 text-sm text-slate-200`}
                            >
                              <DocumentDuplicateIcon className="w-4 h-4" />
                              Duplicate
                            </button>
                          )}
                        </Menu.Item>
                        <Menu.Item>
                          {({ active }) => (
                            <button
                              onClick={(e) => {
                                e.preventDefault();
                                setSelectedProjectId(project.id);
                                setShowDeleteModal(true);
                              }}
                              className={`${
                                active ? 'bg-slate-600' : ''
                              } flex items-center gap-2 w-full px-4 py-2 text-sm text-red-400`}
                            >
                              <TrashIcon className="w-4 h-4" />
                              Delete
                            </button>
                          )}
                        </Menu.Item>
                      </Menu.Items>
                    </Menu>
                  </div>
                  <h3 className="font-semibold text-white mb-1">{project.name}</h3>
                  <p className="text-sm text-slate-400 line-clamp-2 mb-4">
                    {project.description || 'No description'}
                  </p>
                  <div className="flex items-center justify-between text-xs text-slate-500">
                    <span>{project.tables_count || 0} tables</span>
                    <span className="uppercase">{project.database_type}</span>
                  </div>
                </Link>
              </div>
            ))}
          </div>
        )}

        {/* Create Modal */}
        <Modal
          isOpen={showCreateModal}
          onClose={() => setShowCreateModal(false)}
          title="Create New Project"
          description="Start a new database schema design project"
        >
          <form onSubmit={handleCreate} className="space-y-4">
            <Input
              label="Project Name"
              value={newName}
              onChange={(e) => setNewName(e.target.value)}
              placeholder="My Database"
              autoFocus
            />
            <Input
              label="Description (optional)"
              value={newDescription}
              onChange={(e) => setNewDescription(e.target.value)}
              placeholder="A brief description of your project"
            />
            <Select
              label="Database Type"
              value={newDbType}
              onChange={(e) => setNewDbType(e.target.value as DatabaseType)}
              options={DATABASE_TYPES}
            />
            <div className="flex justify-end gap-3 pt-4 border-t border-slate-700">
              <Button
                type="button"
                variant="ghost"
                onClick={() => setShowCreateModal(false)}
              >
                Cancel
              </Button>
              <Button type="submit" isLoading={isCreating}>
                Create Project
              </Button>
            </div>
          </form>
        </Modal>

        {/* Delete Modal */}
        <Modal
          isOpen={showDeleteModal}
          onClose={() => setShowDeleteModal(false)}
          title="Delete Project"
          description="This action cannot be undone"
        >
          <p className="text-slate-300 mb-6">
            Are you sure you want to delete this project? All tables, columns,
            and relationships will be permanently removed.
          </p>
          <div className="flex justify-end gap-3">
            <Button
              variant="ghost"
              onClick={() => setShowDeleteModal(false)}
            >
              Cancel
            </Button>
            <Button variant="danger" onClick={handleDelete}>
              Delete Project
            </Button>
          </div>
        </Modal>
      </div>
    </Layout>
  );
}
