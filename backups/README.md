# Backup do Banco de Dados (`postgres-ccdae`)

Backup completo em formato custom (`pg_dump -Fc -Z 9`) gerado em `2026-12-15`, dividido em partes de até 45 MB para compatibilidade com o limite de 100 MB por arquivo do GitHub.

## Como restaurar

```bash
cat backups/ccdae_data_20261215.dump.part_* > /tmp/ccdae_data_20261215.dump
pg_restore -U postgres -d data --clean --if-exists /tmp/ccdae_data_20261215.dump
```
