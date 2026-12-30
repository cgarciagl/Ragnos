# Ragnos DevTools: the Chrome extension

[**Ragnos DevTools**](https://github.com/cgarciagl/ragnos-devtools) adds a **Ragnos** panel to Chrome's developer tools (F12). With your application open, it shows its modules and the fields of each one, and checks which pages your user can open.

![Ragnos panel in the developer tools, with the demo's modules and the fields of the product lines](img/devtools-panel.jpg)

## Installation

The extension is loaded from its folder:

1. Get the code: `git clone https://github.com/cgarciagl/ragnos-devtools.git`, or on GitHub **Code → Download ZIP** and unzip it.
2. Open `chrome://extensions` and turn on **Developer mode**.
3. Click **Load unpacked** and select the `ragnos-devtools` folder (the one that contains `manifest.json`).
4. Open your application, press F12 and choose the **Ragnos** tab. If you don't see it, it is in the **»** menu. If the tools were already open, close and reopen them.

Don't delete or move the folder: Chrome reads the extension from there. To update it, download the new version into the same folder and click the extension's reload button in `chrome://extensions`.

## Usage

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
- It only sends requests when you click **Explore** or **Check pages**, and always to read: it never creates, changes or deletes records.
- It sends no data to third parties.

## Language

The panel is available in Spanish, English and Portuguese, and follows Chrome's language; in any other language it appears in English. Module names and labels come from your application, in the language it uses.

## If something doesn't work

| Message | What to check |
|---|---|
| *This tab cannot be read* | The tab has no web page open (for example, `chrome://extensions`). Open your application and click **Detect**. |
| *…/api/openapi.json was not found* | The base URL is not the application's, or the routes of the `api` group are missing from `app/Config/Routes.php`. |
| *The application does not show its API description* | In production, sign in as an administrator. It may also be turned off with `$Ragnos_openapi_enabled`. |
| *Only the site in the open tab can be explored* | You typed the URL of another site. Open it in the tab first. |
