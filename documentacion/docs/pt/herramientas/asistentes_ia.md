# Ragnos com assistentes de IA

Cursor, GitHub Copilot, Claude Code e outros assistentes escrevem um código Ragnos muito melhor quando sabem como o framework funciona. Sem esse contexto costumam fazer o que fariam em qualquer projeto PHP: escrever models, formulários e ações de gravação que no Ragnos **sobram**, ou inventar métodos que não existem.

Por isso cada projeto Ragnos (ZIP ou Composer) já traz as instruções para eles. Você não precisa configurar nada.

## Quais arquivos o seu projeto traz

| Arquivo | Quem o lê |
| :-- | :-- |
| `ai/ragnos-guide.md` | O guia completo para assistentes: datasets, campos, `addSearch`, hooks, modo API, erros comuns. Os demais arquivos apontam para cá. |
| `AGENTS.md` | Claude Code, Codex, Cursor e outros agentes que seguem a convenção `AGENTS.md`. |
| `CLAUDE.md` | Claude Code (remete a `AGENTS.md`). |
| `.cursor/rules/ragnos.mdc` | Cursor (regra sempre ativa para `app/`). |
| `.github/copilot-instructions.md` | GitHub Copilot no VS Code e no GitHub. |

```
            ai/ragnos-guide.md   (uma única fonte)
          ┌─────────┬─────────┬──────────────┐
          ▼         ▼         ▼              ▼
     AGENTS.md  CLAUDE.md  .cursor/rules  .github/copilot-instructions.md
```

O guia está em inglês porque é o idioma em que os assistentes se saem melhor; eles responderão em português se você lhes escrever em português. Você pode acrescentar as suas próprias regras (por exemplo, convenções de nomes da sua empresa) no final de `AGENTS.md`.

## No site

- `https://ragnos.build/llms.txt`: mapa da documentação para modelos de linguagem.
- `https://ragnos.build/llms-full.txt`: o mesmo guia de `ai/ragnos-guide.md` em uma única página, útil para colá-lo em um chat ou dá-lo a uma ferramenta que não vê o seu projeto.

## Como pedir coisas ao assistente

O que funciona melhor é pedir em termos de datasets:

> Crie o dataset `Escola/Alunos` para a tabela `alunos`. A matrícula é a chave e quem a digita é o usuário. `turma_id` é buscado em `Escola/Turmas`. A situação é um dropdown com Ativo e Inativo. Mostre na grade nome, turma e situação.

> Em `Escola/Notas`, impeça salvar uma nota maior que 10 e, se o aluno está inativo, mostre um erro.

Para começar a partir de uma tabela existente, gere primeiro o controlador com `php spark ragnos:make` e peça ao assistente que o ajuste; assim ele parte dos tipos e da chave que o Ragnos detectou.

!!! tip "Revise sempre o que ele gera"

    O assistente pode errar. Sinais de que ele não seguiu o guia: cria um model para um dataset, escreve um método `save()`, usa `$_POST` ou se esquece de `checkLogin()`. Peça que refaça "seguindo ai/ragnos-guide.md".

## Manter o guia em dia

Se você atualizar o Ragnos, copie também a pasta `ai/` e os arquivos da tabela acima da nova versão (veja [Atualizar o Ragnos](../fundamentos/actualizacion.md)). A suíte de testes do Ragnos verifica se cada método, função e comando que o guia menciona existe de verdade.

## Conectar o assistente aos seus dados

Além de ajudar você a escrever código, um assistente pode consultar (e, se você permitir, modificar) os dados da sua aplicação com o [servidor MCP](mcp.md): `php spark ragnos:mcp --no-header --user=admin`.
