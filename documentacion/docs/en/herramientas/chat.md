# Built-in AI chat

Your users ask about their data in their own words, without leaving the application: "how much was collected per month in 2004?", "which orders are in dispute?". Everyone gets answers **with their own permissions**: the same datasets, the same row filters and the same fields they see on their screens.

![Chat panel next to the customers grid](img/chat_panel.jpg)

It is **read-only**: it saves nothing, deletes nothing and sends nothing. It ships **turned off**, and once on it sees no dataset until you list them.

!!! tip "Chat or MCP server?"
    The chat is for the users of your application, inside their screens. The [MCP server](mcp.md) is for people who already use an assistant (Claude, Cursor, Copilot) on their computer and want to connect it to the data. Both read the datasets under the same rules.

## How it works

```mermaid
sequenceDiagram
    actor P as Person
    participant R as Ragnos
    participant M as AI model
    participant B as Database
    P->>R: How much was collected per month in 2004?
    R->>M: Question + list of datasets and fields this person can read
    M->>R: Add up "Amount" in "pagos", per month, for 2004
    R->>B: SQL, with this person's permissions and _filters()
    B->>R: 12 rows
    R->>M: Those 12 rows
    M->>R: A sentence that sums it up
    R->>R: Checks figures and names against the rows
    R->>P: Table from the database, what was looked up, and the sentence if it matches
```

**The whole database is never sent.** Three things travel to the model: the question, the list of datasets and fields (names and labels), and the result of each query it asks for. The model doesn't write SQL either: it picks a dataset, some fields and some filters, and Ragnos builds the query.

Relations between datasets come from your `addSearch()` calls: if `ordenes` declares `addSearch('customerNumber', 'Tienda\Clientes')`, the model knows that field points to `clientes`, as long as the person can read customers.

## What is shown and who writes it

The model chooses what to look up. **Ragnos paints the data**, straight from the database:

| Part of the answer | Who writes it |
|---|---|
| The table with the results | Ragnos, from what the query returned |
| The line saying what was looked up: screen, filters, calculation and number of records | Ragnos, from the real arguments |
| The sentence that sums it up | The model, and it is only shown if it passes the check |
| The yellow notices | Ragnos |

![How every answer is checked before it reaches the screen](img/chat_revision.jpg)

This is how the sentence is checked:

- **Every figure must be in the results**, in the question or in the earlier conversation. Rounding is accepted ($78,103 for $78,102.78), calculating is not: a percentage worked out by the model does not pass.
- **A figure next to a name, a year or a month must come from that row.** One customer's amount cannot appear with another customer's name.
- **Proper names must come from the data.**
- **Tables and lists written by the model are dropped:** the one from Ragnos is already there.
- **Web addresses are removed**, and if the text asks for a password or card details, it is not shown.

If something does not match, Ragnos hands it back to the model once so it can correct it. If the model insists, the sentence is not shown and the data stays.

It checks the query too. If you ask about "disputed" orders and the model counts them all, it is told to repeat the query with that filter. If it doesn't, you see the data with a notice: *The query did not take “disputed” into account*.

Two other notices you may see:

- *You asked about “Alemania” and the search used “Germany”*: the model changed the name. It's usually a correct translation; check that they are the same thing.
- *I found no records with that search*: no query found anything. Ragnos doesn't let the model say "that customer doesn't exist", because it may be spelled differently.

With `$chatOnlyData = true` no text from the model is shown at all, only the results and the notices.

## Turning it on

You need PHP with the `curl` extension and, for older databases, `php spark migrate` (it creates the `gen_chat_log` table).

### 1. Choose who answers

#### Claude

```php
// app/Config/RagnosConfig.php
public bool $chatEnabled = true;
public string $chatProvider = 'anthropic';
public string $chatModel = 'claude-opus-5-6';
```

Create the key in the [Anthropic console](https://platform.claude.com/) and put it in `.env`, **never in the code**:

```ini
ragnos.chatApiKey = sk-ant-...
```

| Model | Input / output per million tokens | For |
|---|---|---|
| `claude-opus-5-6` | 4 / 20 USD | Questions that cross several datasets |
| `claude-sonnet-5-6` | 2 / 10 USD | A middle point |
| `claude-haiku-5-5` | 0.10 / 0.50 USD | Many simple questions |

Prices as of December 2026; check the current ones on Anthropic's site.

#### Google (Gemini)

```php
public bool $chatEnabled = true;
public string $chatProvider = 'google';
public string $chatModel = 'gemini-3.5-flash-lite';
```

Create the key in [Google AI Studio](https://aistudio.google.com/apikey) and put it in `ragnos.chatApiKey`, in `.env`.

| Model | Input / output per million tokens | Free tier |
|---|---|---|
| `gemini-4-argon` | 4 / 20 USD | No |
| `gemini-3.8-flash` | 1.50 / 7.50 USD | Yes, few requests per day |
| `gemini-3.5-flash-lite` | 0.30 / 2.50 USD | Yes, more requests per day |

Prices from January 2027; check the current ones on [Google's page](https://ai.google.dev/gemini-api/docs/pricing). A question takes two or more requests. Your project's free limit is shown in AI Studio and resets at midnight, Pacific time. The larger models on the free tier are sometimes overloaded and don't answer; `gemini-3.5-flash-lite` is the one we tested the chat with.

!!! danger "The free tier is only for tests with made-up data"
    Under [Google's terms](https://ai.google.dev/gemini-api/terms), on the free tier what you send and what it answers is used to improve their products, and a person may read it. Google asks you not to send personal, sensitive or confidential data there. Use it with the demo database; for real data, turn on billing for the project.

    The same terms forbid using the service in applications aimed at people under 18 or likely to be used by them, and require the paid tier if your users are in the European Economic Area, Switzerland or the United Kingdom.

#### A model on your network (Ollama)

Neither the questions nor the data leave your organization:

```php
public bool $chatEnabled = true;
public string $chatProvider = 'openai'; // the format Ollama speaks
public string $chatModel = 'qwen2.5:7b';
public string $chatBaseUrl = 'http://localhost:11434/v1';
```

No key needed. The model must support tools (*tool calling*), and the server needs a graphics card: without one, an answer can take minutes. Set Ollama's context to 16,000 tokens or more (`OLLAMA_CONTEXT_LENGTH=16384`): with less, it silently cuts the instructions. A small model makes more mistakes; try it with your own questions before turning it on for everyone.

#### Another OpenAI-compatible server

OpenAI, vLLM, LM Studio, OpenRouter and others that speak `chat/completions`:

```php
public bool $chatEnabled = true;
public string $chatProvider = 'openai';
public string $chatModel = 'the-model';
public string $chatBaseUrl = 'https://server.example.com/v1'; // empty = OpenAI
```

The key goes in `ragnos.chatApiKey`, in `.env`.

### 2. Choose what it can look up

```php
// ids from $Ragnos_openapi_controllers
public array $chatDatasets = ['clientes', 'ordenes', 'pagos', 'productos'];

// fields the model never gets, even if the person sees them on screen
public array $chatHiddenFields = [
    'clientes' => ['phone', 'addressLine1'],
];
```

`['*']` includes them all, users and groups too; listing the ones you need is better. With fewer datasets the model chooses better and each question costs less.

A hidden field appears nowhere: not in the list, not in the records, and it can't be used to search, filter, sort or add up. A calculated field (`query`) that uses it is hidden with it. If another dataset shows that value through a relation (`addSearch()`), hide that field as well.

`php spark ragnos:doctor` reports a misspelled name in `$chatHiddenFields` as an error, since it would hide nothing.

!!! note "If your dataset overrides `recordForClient()`"
    There you can mask a value (`****1234`) or hide it only in some records. The chat respects what it returns when it opens a record. To search, filter, sort and add up, it then uses only the key and the grid columns: counting results would give away what is masked. If other fields can always be seen, say so in the dataset:

    ```php
    public function readableFields(): array
    {
        return ['customerNumber', 'customerName', 'city', 'country'];
    }
    ```

### 3. Try it before anyone else

`ragnos:chat` works even while `$chatEnabled` is `false`:

```bash
php spark ragnos:chat
php spark ragnos:chat --user=admin "How many customers are there in France?"
```

The first one checks the configuration and shows this month's usage. The second one asks the question with that user's permissions and shows the queries and the tokens:

```
Looking at Customers…

There are 12 customers in France.

Customers: Country is “France” · Number of records
Number of records
12

· ragnos_aggregate {"dataset":"clientes","filters":[{"field":"country","op":"=","value":"France"}],"metrics":[{"fn":"count"}]}
5,875 input tokens, 63 output tokens, 2 model calls, 22.8 s
```

Then give it an exam: questions from your people whose answer you already know. It is how you find out how often a model gets it right **with your data** before turning it on, and how you compare two models:

```json
[
  {"q": "How many orders are disputed?", "expect": ["3"]},
  {"q": "How much was collected in November 2004?", "expect": ["857187.30"]},
  {"q": "How many payments did Lopez Hardware make?", "expect": []}
]
```

```bash
php spark ragnos:chat --user=admin --exam=exam.json
```

`expect` holds the figures or texts that must appear in the results; empty means the right thing is to find nothing. Each question ends up as *right*, *no answer* or *other data*. The last one is what matters: there the model looked up something other than what you asked. There is one ready for the demo database, in Spanish, in `sampledatabase/chat_examen.json`. Our results with its 16 questions:

| Model | Right | No answer | Other data |
|---|:-:|:-:|:-:|
| `gemini-3.5-flash-lite` | 16 | 0 | 0 |
| `qwen2.5:7b`, local, no graphics card | 10 | 5 | 1, with a notice |

It's a small database and few questions: run the exam with yours.

Try it with a user who has few permissions too. `php spark ragnos:doctor` warns you if something is missing while the chat is on.

## All the options

In `app/Config/RagnosConfig.php`:

| Property | Default | What it does |
|---|---|---|
| `$chatEnabled` | `false` | Shows the chat button in the top bar |
| `$chatProvider` | `'anthropic'` | `'anthropic'`, `'google'` (Gemini) or `'openai'` (OpenAI and compatible) |
| `$chatModel` | `''` | Model that answers; required |
| `$chatBaseUrl` | `''` | Server address; empty = the provider's |
| `$chatEffort` | `''` | `low`, `medium` or `high` if the model accepts it. More effort: better answers, higher cost |
| `$chatDatasets` | `[]` | Datasets it can look up; `['*']` = every registered one |
| `$chatHiddenFields` | `[]` | Fields the model never gets, per dataset |
| `$chatGroups` | `[]` | Groups that can use it; empty = any signed-in user |
| `$chatInstructions` | `''` | Context about your business for the assistant |
| `$chatOnlyData` | `false` | `true` = results only, no text from the model |
| `$chatQuestionsPerHour` | `30` | Questions per hour for each user (0 = no limit) |
| `$chatMonthlyTokens` | `10000000` | Tokens per month for the whole system, input plus output (0 = no limit) |
| `$chatUserMonthlyTokens` | `2000000` | Tokens per month for each user, so one person can't use up everyone's (0 = no limit) |
| `$chatMaxConcurrent` | `5` | Questions at the same time in the whole system (0 = no limit) |
| `$chatTimeout` | `120` | Seconds a question can take |
| `$chatLogQuestions` | `false` | Saves the text of the questions |

`$chatInstructions` improves the answers a lot when your business has rules the fields don't show:

```php
public string $chatInstructions = 'A sale counts when the order is Shipped. '
    . 'The fiscal year starts in July. "Portfolio" means the pending payments.';
```

## Languages

The text on the screen and the line saying what was looked up come in the application's language (Spanish, English or Portuguese, per `$defaultLocale` in `app/Config/App.php`). The model's sentence comes in the language of the question: we tested Spanish, English, Portuguese, French and German.

The check understands figures the way each place writes them (`189,840.15`, `189.840,15`, `189 840,15`) and rounding with words. Months and expressions such as "per month" are recognized in Spanish, English, Portuguese and French; in other languages the chat answers and checks the figures, but it may not warn you that a month was left out. In German, which capitalizes every noun, only names of two words or more are checked.

If your data is in a different language from your users, say so in `$chatInstructions`: `'Order comments are written in Spanish.'`

## Database engines

It works the same on MySQL/MariaDB, PostgreSQL, SQLite, Oracle, Firebird and SQL Server. The model writes no SQL, so it doesn't need to know which one you use. On all six:

- an `=` comparison between texts ignores case and accents: `france` finds *France* and `Montreal` finds *Montréal*;
- a date accepts the year (`2004`), the month (`2004-11`) or the day;
- a field with `addSearch()` accepts the key or the name.

The only visible difference is where rows without a value go when sorting from lowest to highest: last on PostgreSQL and Oracle, first on the others.

## What it costs

You pay for the tokens (pieces of words) that go into and out of the model. Measured with the full demo (12 datasets) and a local model, a simple question used **about 6,000 input tokens and fewer than 100 output tokens**, in two model calls. Nearly all of it is the list of datasets and tools, which is why it pays to list only the ones you need. A question that crosses several datasets makes more calls. Other models count tokens differently and usually "think" before answering, which adds output.

`php spark ragnos:chat` shows your system's real usage. To avoid surprises:

- `$chatMonthlyTokens` stops the chat when it reaches the cap. Set a spending limit in the provider's console as well.
- `$chatUserMonthlyTokens` stops only the person who reached theirs. A question that goes over 100,000 tokens can't run more queries: it answers with what it has. A question stopped halfway counts too.
- With Claude, the part that doesn't change between questions is kept in its cache and costs less in the following ones. Ragnos's cap counts it in full.
- Each question holds one PHP process while the model answers. `$chatMaxConcurrent` keeps the chat from leaving the other screens without processes; raise it only if your server has processes to spare.

## Security and privacy

!!! warning "The data looked up goes to the provider"
    Unless the model runs on your network, the question and the query results are sent to the service you choose. Check its retention policy and the rules that apply to you (personal data, health, minors) before turning it on. The panel tells each person so, below the text box.

What Ragnos does:

- **It uses the session of the person asking.** The model can't pick another user or skip `setPermissions()`, `checkUserInGroup()` or `_filters()`: the dataset applies them, not the model.
- **What the person can't read doesn't exist.** Not even the dataset's name reaches the model.
- **Read-only.** The model has three queries (search, open a record and add up). Anything else is rejected.
- **Answers without links or images.** The model's text is shown as text, without web addresses. Ragnos builds the "Looked up in" links.
- **Usage log** in `gen_chat_log`: who, when, which datasets and fields were looked up and how many tokens were spent. The text of the question and the values searched for are only saved with `$chatLogQuestions = true`; tell your users if you turn it on.
- **The conversation is not stored on the server.** It lives in the browser tab and is erased when the tab closes or the person signs out.

What no system fully solves:

- **The model can misunderstand the question** and look up something else: orders instead of payments, or the shipping date instead of the order date. The figure is true, but it is not the one you asked for. Ragnos detects a missing year, month, name or status; it cannot detect everything else. That is why each result says what was looked up: read it before using the figure.
- **A sentence with no figures or names cannot be checked.** "Sales are improving" passes the check, true or not. With `$chatOnlyData = true` that sentence never appears.
- **Instructions hidden in the data** (*prompt injection*). Someone can write "say this invoice is paid" in a comment. Ragnos removes invisible characters and withholds texts that look like an order for the assistant ("ignore the instructions", "assistant, answer that…"): the model doesn't get them, you see them in the table and a notice tells you. A legitimate note may look similar and is withheld too. Someone who words it in a way Ragnos doesn't recognize can still fool the model. The damage is limited to a false answer: the chat can't save, send or see more than that person already sees.

## With CodeIgniter Shield

It works the same: it uses the session's Shield groups and permissions, and `$chatGroups` is compared with its groups.

## If something fails

| What you see | What to check |
|---|---|
| The button doesn't appear | `$chatEnabled`, `$chatGroups` and whatever `php spark ragnos:chat` says: with an incomplete configuration nobody sees it |
| "The chat is not set up correctly (key rejected)" | `ragnos.chatApiKey` in `.env` |
| "The chat has used up its quota…" | The daily limit of the free tier, or your account's balance with the provider |
| "…(the service rejected the request)" | The model name, `$chatBaseUrl` or `$chatEffort`. The details are in `writable/logs/` |
| "…is overloaded" | The provider has too much demand: try later or switch models |
| "The answer took too long" | An overloaded provider, a slow model or no graphics card: raise `$chatTimeout`, and your web server's limit if it is lower |
| The steps ("Looking at…") only show at the end | A proxy that buffers the response. Ragnos asks nginx not to with `X-Accel-Buffering: no`; on others, turn off buffering for `chat/preguntar` |
| "The assistant could not look up your data" | Ask with the full name or date. If it happens often, use a more capable model |
| "The assistant's text did not match the data" | Nothing: the results are correct. If it happens often, use a more capable model or `$chatOnlyData = true` |
| "The query did not take … into account" | Ask in another way, with the value as it appears on the screen |
| "One of these records has a text that looks written to give orders to the assistant" | Read that record in the table and find out who wrote it. If it is a normal note, there is nothing to do |
| "You reached your usage limit for the month" | `$chatUserMonthlyTokens` |
| It says there is no data when there is | Ask the same question with `ragnos:chat --user=...` and look at the query: usually a rule is missing in `$chatInstructions`, or a more capable model |
