# Ragnos DevTools privacy policy

Effective December 30, 2026.

[Ragnos DevTools](devtools.md) is an extension for Chrome and Microsoft Edge that helps develop applications built with Ragnos. **It does not collect data, does not send it to its authors or to third parties, does not sell it, and uses no analytics or advertising.**

## What information it handles

Everything happens on your computer, and only while DevTools is open on a page:

| Information | What for | Where it stays |
|---|---|---|
| Requests of the page you inspect: address, values sent, status, times and error messages | Showing what each request did | In DevTools' memory. Lost when you close it |
| Description of the modules (`/api/openapi.json`) and, if you added the helper file, SQL queries, permissions and field rules | Showing them in the panel | In DevTools' memory. Lost when you close it |
| Base address you correct by hand | Remembering it next time | In the extension's local storage, until you uninstall it or click **Detect** |

The extension hides the passwords, tokens and cookies it recognizes before keeping the request in memory.

The helper file is optional, you install it in your own project and it only works in development. It keeps its records on your server, for one hour at most.

## When information leaves the extension

Only when you ask for it:

- **Copy for AI** puts a text on the clipboard. The extension does not send it to any assistant: you decide where to paste it.
- **Send to PyroStudio** hands that SQL query to PyroStudio, a program installed on your computer, through the browser's native messaging. It does not go over the internet.
- Requests to your application are made by the page you have open, and go to its own server.

## Permissions

The only permission is `nativeMessaging`, for **Send to PyroStudio**. The extension asks for no access to any site and does not run remote code.

## Limited use

The use of information received from Google APIs adheres to the [Chrome Web Store User Data Policy](https://developer.chrome.com/docs/webstore/program-policies/policies), including the Limited Use requirements.

## Contact and changes

The code is public. For privacy questions, open an issue at [github.com/cgarciagl/ragnos-devtools](https://github.com/cgarciagl/ragnos-devtools/issues). If this policy changes, the date above is updated.
