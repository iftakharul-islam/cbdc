# Database Schema Designer

A web-based database designer and schema management tool with visual schema design, SQL/CSV import/export, and AI-powered features.

![Database Schema Designer](https://via.placeholder.com/800x400?text=Database+Schema+Designer)

## Features

### Core Features
- **Visual Schema Designer** - Drag-and-drop table design using React Flow
- **Multi-Database Support** - MySQL, PostgreSQL, SQLite, SQL Server
- **User Authentication** - Secure user accounts with Laravel Sanctum
- **Multi-Tenant Projects** - Each user can have multiple schema projects

### Import/Export
- **SQL Import** - Parse CREATE TABLE statements and import existing schemas
- **CSV Import** - Generate schema from CSV files with AI-powered type inference
- **SQL Export** - Generate database-specific SQL (MySQL, PostgreSQL, SQLite, SQL Server)
- **JSON Export** - Export complete schema as JSON
- **CSV Export** - Export table structure as CSV
- **Laravel Migrations** - Generate Laravel migration files

### AI-Powered Features
- **Auto Relationship Detection** - Automatically detect potential foreign keys
- **Data Type Inference** - Smart column type suggestions based on naming conventions
- **Index Suggestions** - Get recommendations for optimal indexes
- **Schema Normalization** - Suggestions for schema improvements

## Tech Stack

### Backend
- **Laravel 11** - PHP Framework
- **Laravel Sanctum** - API Authentication
- **MySQL/PostgreSQL** - Database

### Frontend
- **React 18** - UI Library
- **React Flow** - Visual diagram editor
- **TypeScript** - Type safety
- **Tailwind CSS** - Styling
- **Zustand** - State management
- **React Query** - Data fetching
- **Vite** - Build tool

## Installation

### Requirements
- PHP 8.2+
- Composer
- Node.js 18+
- MySQL 8.0+ or PostgreSQL 14+

### Setup

1. **Clone the repository**
```bash
git clone <repository-url>
cd cbdc
```

2. **Install PHP dependencies**
```bash
composer install
```

3. **Install Node.js dependencies**
```bash
npm install
```

4. **Configure environment**
```bash
cp .env.example .env
php artisan key:generate
```

5. **Configure database** in `.env`
```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=schema_designer
DB_USERNAME=root
DB_PASSWORD=
```

6. **Run migrations**
```bash
php artisan migrate
```

7. **Build frontend assets**
```bash
npm run build
```

8. **Start the development server**
```bash
# Terminal 1 - Laravel
php artisan serve

# Terminal 2 - Vite (for development)
npm run dev
```

## API Endpoints

### Authentication
- `POST /api/auth/register` - Register new user
- `POST /api/auth/login` - Login
- `POST /api/auth/logout` - Logout
- `GET /api/auth/user` - Get current user

### Projects
- `GET /api/projects` - List projects
- `POST /api/projects` - Create project
- `GET /api/projects/{id}` - Get project with schema
- `PUT /api/projects/{id}` - Update project
- `DELETE /api/projects/{id}` - Delete project
- `POST /api/projects/{id}/duplicate` - Duplicate project

### Tables
- `POST /api/tables` - Create table
- `GET /api/tables/{id}` - Get table
- `PUT /api/tables/{id}` - Update table
- `DELETE /api/tables/{id}` - Delete table
- `POST /api/tables/positions` - Update table positions

### Columns
- `POST /api/columns` - Create column
- `POST /api/columns/batch` - Create multiple columns
- `PUT /api/columns/{id}` - Update column
- `DELETE /api/columns/{id}` - Delete column
- `POST /api/columns/reorder` - Reorder columns

### Relationships
- `POST /api/relationships` - Create relationship
- `PUT /api/relationships/{id}` - Update relationship
- `DELETE /api/relationships/{id}` - Delete relationship

### Import
- `POST /api/import/sql` - Import SQL
- `POST /api/import/sql/parse` - Parse SQL (preview)
- `POST /api/import/csv` - Import CSV
- `POST /api/import/csv/parse` - Parse CSV (preview)
- `POST /api/import/json` - Import JSON schema

### Export
- `GET /api/export/projects/{id}/sql` - Export as SQL
- `GET /api/export/projects/{id}/json` - Export as JSON
- `GET /api/export/projects/{id}/csv` - Export as CSV
- `GET /api/export/projects/{id}/laravel` - Export as Laravel migrations

### AI Features
- `GET /api/ai/projects/{id}/detect-relationships` - Detect relationships
- `POST /api/ai/projects/{id}/apply-relationships` - Apply detected relationships
- `POST /api/ai/infer-types` - Infer data types
- `GET /api/ai/tables/{id}/suggest-indexes` - Suggest indexes
- `GET /api/ai/projects/{id}/suggest-normalization` - Normalization suggestions

## Database Schema

```sql
-- Projects
CREATE TABLE projects (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    user_id BIGINT NOT NULL,
    name VARCHAR(255) NOT NULL,
    description TEXT,
    database_type ENUM('mysql', 'postgresql', 'sqlite', 'sqlserver'),
    settings JSON,
    created_at TIMESTAMP,
    updated_at TIMESTAMP,
    deleted_at TIMESTAMP
);

-- Tables
CREATE TABLE schema_tables (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    project_id BIGINT NOT NULL,
    name VARCHAR(255) NOT NULL,
    comment TEXT,
    position JSON,
    color VARCHAR(20),
    created_at TIMESTAMP,
    updated_at TIMESTAMP
);

-- Columns
CREATE TABLE schema_columns (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    schema_table_id BIGINT NOT NULL,
    name VARCHAR(255) NOT NULL,
    type VARCHAR(50) NOT NULL,
    length VARCHAR(20),
    nullable BOOLEAN DEFAULT FALSE,
    default_value VARCHAR(255),
    is_primary_key BOOLEAN DEFAULT FALSE,
    is_unique BOOLEAN DEFAULT FALSE,
    is_auto_increment BOOLEAN DEFAULT FALSE,
    is_unsigned BOOLEAN DEFAULT FALSE,
    comment TEXT,
    `order` INT DEFAULT 0,
    created_at TIMESTAMP,
    updated_at TIMESTAMP
);

-- Relationships
CREATE TABLE schema_relationships (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    project_id BIGINT NOT NULL,
    from_table_id BIGINT NOT NULL,
    to_table_id BIGINT NOT NULL,
    from_column_id BIGINT NOT NULL,
    to_column_id BIGINT NOT NULL,
    type ENUM('one-to-one', 'one-to-many', 'many-to-many'),
    name VARCHAR(255),
    on_delete ENUM('cascade', 'set null', 'restrict', 'no action'),
    on_update ENUM('cascade', 'set null', 'restrict', 'no action'),
    created_at TIMESTAMP,
    updated_at TIMESTAMP
);
```

## Configuration

### AI Features (Optional)
To enable AI-powered features, add your OpenAI API key to `.env`:
```env
OPENAI_API_KEY=your-api-key-here
AI_PROVIDER=openai
AI_MODEL=gpt-4o
```

### CORS
Configure allowed origins in `config/cors.php` for production.

### Sanctum
Configure stateful domains in `.env`:
```env
SANCTUM_STATEFUL_DOMAINS=localhost,localhost:5173,your-domain.com
```

## Development

### Running Tests
```bash
php artisan test
```

### Code Style
```bash
# PHP
./vendor/bin/pint

# TypeScript/JavaScript
npm run lint
```

### Build for Production
```bash
npm run build
php artisan config:cache
php artisan route:cache
```

## License

MIT License - see LICENSE file for details.

## Contributing

1. Fork the repository
2. Create a feature branch
3. Make your changes
4. Run tests
5. Submit a pull request

## Support

For issues and feature requests, please use the GitHub issue tracker.
