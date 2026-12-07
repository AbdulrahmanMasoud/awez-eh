#!/usr/bin/env bash
# Mounted over the postgis image's own 10_postgis.sh in production (compose.production.yaml),
# which would load PostGIS, topology and the tiger geocoder into the new database. The first
# migration creates the two extensions the app uses (postgis, pg_trgm), as in development.
set -euo pipefail
echo "The app's migrations create the extensions it needs."
