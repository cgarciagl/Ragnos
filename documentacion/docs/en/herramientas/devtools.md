# Ragnos DevTools: the Chrome extension

[**Ragnos DevTools**](https://github.com/cgarciagl/ragnos-devtools) adds a **Ragnos** panel to Chrome's developer tools (F12). With your application open, it answers everyday questions: what the page sent, why it wasn't saved, why a user can't see a module, which SQL queries ran and where a field is declared.

![Requests tab: a save that failed validation, with the field, the message and what was sent](img/devtools-requests.jpg)

It has three parts:

| Part | What it is for | Needs the [helper file](#ayudante) |
|---|---|---|
| [**Requests**](#peticiones) tab | Seeing what each request did and what failed | Only for the SQL, the permissions and the lines of your code |
| [**Modules**](#modulos) tab | Listing the modules and their fields, and checking which pages your user can open | No |
| **Ragnos** sidebar of the [**Elements**](#campo) panel | Knowing which dataset field you selected on the page | For the rules and the line of your code |

## Installation

The extension is loaded from its folder:

1. Get the code: `git clone https://github.com/cgarciagl/ragnos-devtools.git`, or on GitHub **Code → Download ZIP** and unzip it.
2. Open `chrome://extensions` and turn on **Developer mode**.
3. Click **Load unpacked** and select the `ragnos-devtools` folder (the one that contains `manifest.json`).
4. Open your application, press F12 and choose the **Ragnos** tab. If you don't see it, it is in the **»** menu. If the tools were already open, close and reopen them.

Don't delete or move the folder: Chrome reads the extension from there. To update it, download the new version into the same folder and click the extension's reload button in `chrome://extensions`. If you had a version earlier than 0.4.0, remove it and load it again: its identifier changed.

In Microsoft Edge the steps are the same, from `edge://extensions`.

## Requests { #peticiones }

While DevTools is open, the panel records your application's requests with the name they have in Ragnos: "Clientes · Save" instead of `formProcess`. The ones that failed carry a ✗, and the tab shows how many there are. Select one to see:

- **What happened.** The fields that failed validation with their message, or the 500 error with its file and line.
- **Why can't I see it?** The user's group, which actions `setPermissions()` allows, which groups `checkUserInGroup()` demands, whether `_filters()` can hide records and whether a search or filter is active.
- **Sent.** The form values. Passwords, tokens and cookies appear as •••.
- **SQL queries.** The ones Ragnos ran, with their time. Those that read the table structure are kept apart, collapsed.

![A 403 explained: the user belongs to the INVITADO group and the page demands Administrador](img/devtools-access.jpg)

### Copy for AI

The **Copy for AI** button prepares a summary of the request to paste into an assistant: what was asked, what failed, the field rules, the permissions and the queries. It carries `?` instead of the data, so you can ask for help without sharing your customers' information.

If the problem depends on a value, check **Include data when copying**. Passwords, tokens and cookies stay hidden.

!!! note "Check before pasting"

    Messages written by your own code, for example in a hook, may quote data in wording the extension does not recognize. Read the text before sharing it.

### Send to PyroStudio

Every query has a **Send to PyroStudio** button, which opens it in a [PyroStudio](pyrostudio.md) tab with its line breaks and comments. PyroStudio opens if it was closed and never runs the query on its own: you review it and decide.

It requires PyroStudio 2.0 or later, with **Settings > SQL Editor > Receive queries from the browser** turned on. Queries that were cut short or have hidden values are not sent, because they are no longer the original query.

## Helper file { #ayudante }

SQL queries, permissions and the lines of your code do not travel in Ragnos' responses. For the extension to show them, add a file to your project:

1. Copy `helper/RagnosDevtools.php`, from the extension's folder, to `app/Config/`.
2. At the end of `app/Config/Events.php` add:

    ```php
    if (ENVIRONMENT === 'development') {
        require_once __DIR__ . '/RagnosDevtools.php';
    }
    ```

3. Reload your application with DevTools open.

It works with MySQL, MariaDB, PostgreSQL, SQLite, Oracle, Firebird and SQL Server, and also with [CodeIgniter Shield](../avanzado/autenticacion_integrada.md). It adds about one millisecond to each request.

It is built so that nothing leaks outside your machine:

- It does nothing in production, even if you forget to remove it, nor for visitors from the internet, even if the server was left in `development`.
- Each record can only be read by the session that created it. The others get a 404.
- It does not store what was sent in forms. In queries that mention passwords, tokens or other secrets, every value appears as `?`.
- It keeps at most 100 records, for one hour, in `writable/ragnos-devtools/`.

## The selected field { #campo }

In the **Elements** panel of DevTools, select a form field and open the **Ragnos** sidebar, next to *Styles* (if you don't see it, it is in the **»** menu). It shows the field name, its type, its rules, the last error it had when saving and the controller line where it is declared.

![Ragnos sidebar with the type, the rules and the line where the Description field is declared](img/devtools-field.jpg)

## Modules { #modulos }

![Modules tab, with the demo's modules and the fields of the product lines](img/devtools-panel.jpg)

| Control | What it does |
|---|---|
| **Base URL** | Filled in with the address of the open tab, also when the application lives in a subfolder. If you correct it by hand, it is remembered for that application. |
| **Detect** | Takes the URL from the tab again and forgets the correction. |
| **Explore** | Reads the modules and their fields: name, label, type, whether it is required, whether it is read-only, and its options. |
| **Filter** | Searches by module, path, field or label. |
| **Check pages** | Requests each module with your session and shows the result: `200`, *no permission*, *asks to sign in* or the error code. |
| **API documentation** | Opens Swagger UI (`/api/docs`). |

**Check pages** is useful to review the [permissions per group](../datasets/datasets.md): sign in as a user of each group and see which modules they can open.

The *read-only* mark next to a module means that it doesn't allow creating or changing records.

## Where the modules come from

The panel reads `/api/openapi.json`, the [OpenAPI description](../avanzado/guia_modo_api.md#openapi-documentation) that Ragnos generates. That is why only the controllers registered in `$Ragnos_openapi_controllers`, in `app/Config/RagnosConfig.php`, appear. If a module is missing, add it there.

In development that description is public. In production it requires a session of the administrator group, unless you turn on `$Ragnos_openapi_public`.

## Permissions and privacy

- The extension asks for no permission on any site. The requests are made by the open page itself, with the session you already have there, so it can only explore the site in that tab.
- The only permission it declares is *communicate with cooperating native applications*, for **Send to PyroStudio**. It is only used when you click that button.
- The **Requests** tab reads what DevTools already recorded. The extension only sends requests of its own when you click a button or open the details of a request or field, and always to read: it never creates, changes or deletes records.
- What it records stays in DevTools' memory and is lost when you close it. It sends no data to third parties. Everything is in the [privacy policy](devtools-privacidad.md).

## Language

The panel is available in Spanish, English and Portuguese, and follows Chrome's language; in any other language it appears in English. Module names and labels come from your application, in the language it uses.

## If something doesn't work

| Message | What to check |
|---|---|
| *This tab cannot be read* | The tab has no web page open (for example, `chrome://extensions`). Open your application and click **Detect**. |
| *…/api/openapi.json was not found* | The base URL is not the application's, or the routes of the `api` group are missing from `app/Config/Routes.php`. |
| *The application does not show its API description* | In production, sign in as an administrator. It may also be turned off with `$Ragnos_openapi_enabled`. |
| *The queries and permissions of this request are gone* | More than an hour has passed, or you closed the session that made it. Repeat the action. |
| *To also see the SQL queries…, add the helper file*, and you already added it | Check that `CI_ENVIRONMENT` is `development` and that you open the application through its local address. |
| *Open PyroStudio and turn on…* | PyroStudio is not installed, is earlier than 2.0, or **Receive queries from the browser** is off. |
| *PyroStudio does not authorize this extension yet* | Update PyroStudio. |
| *Only the site in the open tab can be explored* | You typed the URL of another site. Open it in the tab first. |
