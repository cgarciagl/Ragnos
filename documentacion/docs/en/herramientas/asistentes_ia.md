# Ragnos with AI assistants

Cursor, GitHub Copilot, Claude Code and other assistants write much better Ragnos code when they know how the framework works. Without that context they tend to do what they would do in any PHP project: write models, forms and save actions that Ragnos **does not need**, or invent methods that don't exist.

That is why every Ragnos project (ZIP or Composer) already ships instructions for them. There is nothing to configure.

## Files in your project

| File | Who reads it |
| :-- | :-- |
| `ai/ragnos-guide.md` | The full guide for assistants: datasets, fields, `addSearch`, hooks, API mode, common mistakes. The other files point here. |
| `AGENTS.md` | Claude Code, Codex, Cursor and other agents that follow the `AGENTS.md` convention. |
| `CLAUDE.md` | Claude Code (points to `AGENTS.md`). |
| `.cursor/rules/ragnos.mdc` | Cursor (always-on rule for `app/`). |
| `.github/copilot-instructions.md` | GitHub Copilot in VS Code and on GitHub. |

```
            ai/ragnos-guide.md   (single source)
          ┌─────────┬─────────┬──────────────┐
          ▼         ▼         ▼              ▼
     AGENTS.md  CLAUDE.md  .cursor/rules  .github/copilot-instructions.md
```

The guide is in English because assistants perform best with it; they will answer in Spanish if you write to them in Spanish. You can add your own rules (for example, your company's naming conventions) at the end of `AGENTS.md`.

## On the website

- `https://ragnos.build/llms.txt`: documentation map for language models.
- `https://ragnos.build/llms-full.txt`: the same guide as `ai/ragnos-guide.md` on a single page, handy to paste into a chat or give to a tool that can't see your project.

## How to ask the assistant

What works best is asking in terms of datasets:

> Create the dataset `School/Students` for the `students` table. The enrollment number is the key and the user types it. `group_id` is looked up in `School/Groups`. Status is a dropdown with Active and Withdrawn. Show name, group and status in the grid.

> In `School/Grades`, don't allow saving a grade above 10, and show an error if the student has withdrawn.

To start from an existing table, first generate the controller with `php spark ragnos:make` and ask the assistant to refine it; that way it starts from the types and key Ragnos detected.

!!! tip "Always review what it generates"

    The assistant can be wrong. Signs it didn't follow the guide: it creates a model for a dataset, writes a `save()` method, uses `$_POST` or forgets `checkLogin()`. Ask it to redo it "following ai/ragnos-guide.md".

## Keeping the guide up to date

When you upgrade Ragnos, also copy the `ai/` folder and the files in the table above from the new version (see [Upgrading Ragnos](../fundamentos/actualizacion.md)). Ragnos' test suite checks that every method, function and command the guide mentions really exists.

## Connecting the assistant to your data

Besides helping you write code, an assistant can read (and, if you allow it, change) your application's data through the [MCP server](mcp.md): `php spark ragnos:mcp --no-header --user=admin`.
