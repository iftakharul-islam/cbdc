import React, { useEffect } from 'react';
import { Link } from 'react-router-dom';
import {
  FolderIcon,
  TableCellsIcon,
  ArrowPathIcon,
  PlusIcon,
} from '@heroicons/react/24/outline';
import { useProjectStore, useAuthStore } from '@/stores/useStore';
import Button from '@/components/ui/Button';
import Layout from '@/components/Layout';

export default function Dashboard() {
  const { user } = useAuthStore();
  const { projects, fetchProjects, isLoading } = useProjectStore();

  useEffect(() => {
    fetchProjects();
  }, [fetchProjects]);

  const recentProjects = projects.slice(0, 5);

  return (
    <Layout>
      <div className="p-6 lg:p-8 max-w-7xl mx-auto">
        {/* Welcome Section */}
        <div className="mb-8">
          <h1 className="text-2xl font-bold text-white">
            Welcome back, {user?.name?.split(' ')[0]}!
          </h1>
          <p className="text-slate-400 mt-1">
            Here&apos;s an overview of your database design projects
          </p>
        </div>

        {/* Stats */}
        <div className="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
          <div className="card p-6">
            <div className="flex items-center gap-4">
              <div className="w-12 h-12 rounded-lg bg-primary-600/20 flex items-center justify-center">
                <FolderIcon className="w-6 h-6 text-primary-400" />
              </div>
              <div>
                <p className="text-2xl font-bold text-white">{projects.length}</p>
                <p className="text-slate-400 text-sm">Total Projects</p>
              </div>
            </div>
          </div>

          <div className="card p-6">
            <div className="flex items-center gap-4">
              <div className="w-12 h-12 rounded-lg bg-green-600/20 flex items-center justify-center">
                <TableCellsIcon className="w-6 h-6 text-green-400" />
              </div>
              <div>
                <p className="text-2xl font-bold text-white">
                  {projects.reduce((acc, p) => acc + (p.tables_count || 0), 0)}
                </p>
                <p className="text-slate-400 text-sm">Total Tables</p>
              </div>
            </div>
          </div>

          <div className="card p-6">
            <div className="flex items-center gap-4">
              <div className="w-12 h-12 rounded-lg bg-purple-600/20 flex items-center justify-center">
                <ArrowPathIcon className="w-6 h-6 text-purple-400" />
              </div>
              <div>
                <p className="text-2xl font-bold text-white">
                  {projects.filter(p => {
                    const updated = new Date(p.updated_at);
                    const week = new Date();
                    week.setDate(week.getDate() - 7);
                    return updated > week;
                  }).length}
                </p>
                <p className="text-slate-400 text-sm">Active This Week</p>
              </div>
            </div>
          </div>
        </div>

        {/* Recent Projects */}
        <div className="card">
          <div className="px-6 py-4 border-b border-slate-700 flex items-center justify-between">
            <h2 className="font-semibold text-white">Recent Projects</h2>
            <Link to="/projects">
              <Button variant="ghost" size="sm">
                View All
              </Button>
            </Link>
          </div>

          {isLoading ? (
            <div className="p-8 text-center">
              <div className="animate-spin h-8 w-8 border-4 border-primary-500 border-t-transparent rounded-full mx-auto" />
            </div>
          ) : recentProjects.length === 0 ? (
            <div className="p-8 text-center">
              <FolderIcon className="w-12 h-12 text-slate-500 mx-auto mb-4" />
              <p className="text-slate-400 mb-4">No projects yet</p>
              <Link to="/projects">
                <Button leftIcon={<PlusIcon className="w-4 h-4" />}>
                  Create Your First Project
                </Button>
              </Link>
            </div>
          ) : (
            <div className="divide-y divide-slate-700">
              {recentProjects.map((project) => (
                <Link
                  key={project.id}
                  to={`/projects/${project.id}`}
                  className="flex items-center justify-between px-6 py-4 hover:bg-slate-700/50 transition-colors"
                >
                  <div className="flex items-center gap-4">
                    <div className="w-10 h-10 rounded-lg bg-slate-700 flex items-center justify-center">
                      <FolderIcon className="w-5 h-5 text-slate-300" />
                    </div>
                    <div>
                      <p className="font-medium text-white">{project.name}</p>
                      <p className="text-sm text-slate-400">
                        {project.tables_count || 0} tables • {project.database_type}
                      </p>
                    </div>
                  </div>
                  <div className="text-sm text-slate-500">
                    {new Date(project.updated_at).toLocaleDateString()}
                  </div>
                </Link>
              ))}
            </div>
          )}
        </div>

        {/* Quick Actions */}
        <div className="mt-8 grid grid-cols-1 md:grid-cols-2 gap-6">
          <div className="card p-6">
            <h3 className="font-semibold text-white mb-2">Import SQL</h3>
            <p className="text-slate-400 text-sm mb-4">
              Create a new project by importing existing SQL schema
            </p>
            <Link to="/projects?import=sql">
              <Button variant="secondary" size="sm">
                Import SQL
              </Button>
            </Link>
          </div>

          <div className="card p-6">
            <h3 className="font-semibold text-white mb-2">Import CSV</h3>
            <p className="text-slate-400 text-sm mb-4">
              Generate schema from CSV files with AI-powered type inference
            </p>
            <Link to="/projects?import=csv">
              <Button variant="secondary" size="sm">
                Import CSV
              </Button>
            </Link>
          </div>
        </div>
      </div>
    </Layout>
  );
}
