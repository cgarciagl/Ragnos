# docs/

Documentos internos de trabajo del proyecto (planes, decisiones, bitácoras).

**No es la documentación publicada.** La documentación del framework vive en
`documentacion/` (MkDocs, ES/EN). Esta carpeta no se publica en el sitio y se
excluye de los paquetes (`export-ignore` en `.gitattributes`).

| Documento | Estado |
|---|---|
| [plans/postgresql.md](plans/postgresql.md) | Terminado |
| [plans/sqlite.md](plans/sqlite.md) | Terminado |
| [plans/v2.md](plans/v2.md) | En curso |

## Notas de release

`docs/RELEASE_NOTES_X.Y.Z.md` (o `docs/RELEASE_NOTES_X.Y.md` para toda una
serie X.Y.0) es el texto de la release de GitHub del tag `vX.Y.Z`. El primer
título `# …` se quita. Si no existe, se busca la sección `## [X.Y.Z]` de
`CHANGELOG.md`, y si tampoco, GitHub genera las notas. Lo resuelve
`scripts/release-notes.php` dentro de `.github/workflows/package-release.yml`.
Pruébalo con `php scripts/release-notes.php v1.1.0`.

**Las notas de release se escriben en inglés**, igual que el texto de la
release `latest`. Usa `docs/RELEASE_NOTES_1.1.0.md` como plantilla.
