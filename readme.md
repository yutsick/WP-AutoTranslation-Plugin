# Auto Translate with DeepL

WordPress plugin that automatically translates posts to selected languages using the DeepL API and Polylang.

## Requirements

- WordPress 5.6+
- PHP 7.4+
- [Polylang](https://wordpress.org/plugins/polylang/) (free version)
- [DeepL API key](https://www.deepl.com/pro#developer) (free plan — 500,000 characters/month)

## Installation

1. Upload the `auto-translate-deepl` folder to `/wp-content/plugins/`
2. Make sure Polylang is installed and activated with your languages configured
3. Activate the plugin through the **Plugins** menu
4. Go to **Settings → Auto Translate** and enter your DeepL API key

## Configuration

1. Navigate to **Settings → Auto Translate**
2. Enter your DeepL API key and click **Verify Key** to confirm it works
3. Select target languages (currently German is available, more coming soon)
4. Save settings

## How It Works

1. Create and publish a post in your source language
2. The plugin automatically translates the title, content, and excerpt via DeepL API
3. A translated post is created and linked to the original through Polylang
4. The Polylang language link is established on the next admin page load

## Features

- Automatic translation on first publish via DeepL API
- Gutenberg block-aware translation (preserves block structure)
- Batch translation (title + content in a single API call)
- Featured image and taxonomy sync
- Translation status meta box in the post editor
- API key verification with usage stats
- Auto-detection of DeepL Free/Pro API based on key format
- SSL handling for local development environments

## Supported Languages

| Language | Status |
|----------|--------|
| German (Deutsch) | Available |
| English | Coming soon |
| French | Coming soon |
| Spanish | Coming soon |
| Italian | Coming soon |
| Polish | Coming soon |
| Portuguese | Coming soon |
| Dutch | Coming soon |
| Japanese | Coming soon |
| Chinese | Coming soon |

## Author

**Taras Yurchyshyn** — [LinkedIn](https://www.linkedin.com/in/yurchyshyn/)

## License

GPL v2 or later
