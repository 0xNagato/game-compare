# Game Compare 🎮

A premium game discovery and price comparison platform. Built with **Laravel 12**, **React 19**, **Inertia.js**, and a high-performance **Rust** data ingestion backend.

## Architecture

```
┌─────────────────────────────────────────────────────────┐
│                    Game Compare                          │
│                                                          │
│  ┌──────────────────────┐    ┌────────────────────────┐ │
│  │   Laravel 12 (PHP)   │    │   Rust Ingest Engine   │ │
│  │                      │    │   (game-compare-ingest) │ │
│  │  • Filament Admin    │    │                        │ │
│  │  • React 19 + Inertia│    │  • Multi-provider      │ │
│  │  • REST API          │◄──►│    data pipeline       │ │
│  │  • Horizon Queues    │    │  • 63K LOC Rust        │ │
│  │  • Media Resolution  │    │  • 76 CLI binaries     │ │
│  │                      │    │  • Time-series prices  │ │
│  └──────────────────────┘    └────────────────────────┘ │
│              │                          │                │
│              └──────────┬───────────────┘                │
│                         ▼                                │
│              ┌────────────────────┐                      │
│              │   PostgreSQL       │                      │
│              │  (Shared Database) │                      │
│              └────────────────────┘                      │
└─────────────────────────────────────────────────────────┘
```

**Dual-stack design:** Laravel handles the read-heavy workload (admin UI, public API, media resolution), while Rust handles the write-heavy workload (multi-provider ingestion, price tracking, catalog sync). Both share a PostgreSQL database with a carefully designed schema.

## Features

- **Real-Time Price Comparison** — Compare prices across PlayStation Store, Steam, Xbox, and more
- **Dynamic Spotlight** — Algorithmic game discovery powered by real-time metrics
- **Cross-Platform Availability** — Check which platforms a game is available on
- **Premium UI/UX** — Fluid, responsive interface with view transitions and Framer Motion animations
- **Price History** — Time-series tracking with monthly-partitioned tables

## Tech Stack

### Backend (This Repo)
- **Laravel 12** / PHP 8.3
- **Inertia.js** — server-driven SPA
- **Filament** — admin panel
- **Horizon** — Redis queue management
- **Fortify** — authentication
- **Pest** — testing framework
- **PHPStan** — static analysis

### Frontend
- **React 19** / TypeScript
- **Tailwind CSS 4**
- **Framer Motion** — animations
- **Vite** — build tooling

### Data Layer
- **PostgreSQL** — primary database with advanced indexing and materialized views
- **Redis** — caching, queues, sessions
- **Spatie Media Library** — media management

### Companion: [game-compare-ingest](https://github.com/0xNagato/game-compare-ingest)
High-performance Rust backend for data ingestion (63K LOC, 76 binaries, 12 provider integrations).

## Project Scale

| Metric | Count |
|--------|-------|
| PHP Lines of Code | ~48,000 |
| React/TypeScript LOC | ~27,000 |
| Eloquent Models | 18 |
| Artisan Commands | 45 |
| Queue Jobs | 32 |
| Database Migrations | 196 (shared with ingest) |

## Code Organization

```
app/
├── Actions/           # Single-responsibility action classes
│   ├── Compare/       # Comparison engine with spotlight/matching
│   └── Fortify/       # Authentication actions
├── Console/Commands/  # 45 Artisan commands for data management
├── DataTransferObjects/  # Typed DTOs for media and data flow
├── DTOs/              # Additional DTO layer for API responses
├── Events/            # Domain events
├── Http/
│   ├── Controllers/   # API + page controllers
│   ├── Middleware/     # Request pipeline
│   └── Requests/      # Form request validation
├── Jobs/              # 32 queue jobs
│   ├── Enrichment/    # Batch data enrichment pipelines
│   └── Propagation/   # Cross-system data sync
├── Listeners/         # Event listeners
├── Models/            # 18 Eloquent models
├── Observers/         # Model lifecycle hooks
├── Providers/         # Service providers
└── Support/           # Helpers (media resolution, platform detection, strings)
```

## Setup

```bash
# Clone
git clone https://github.com/0xNagato/game-compare.git
cd game-compare

# Install dependencies
composer install
npm install

# Environment
cp .env.example .env
php artisan key:generate

# Database
php artisan migrate

# Development
php artisan serve
npm run dev
```

## Testing

```bash
# Run test suite
php artisan test

# With coverage
php artisan test --coverage
```

## Related

- **[game-compare-ingest](https://github.com/0xNagato/game-compare-ingest)** — Rust data ingestion engine (companion repo)

## License

MIT
