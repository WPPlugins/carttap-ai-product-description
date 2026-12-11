=== CartTap – AI Product Description Generator for WooCommerce ===
Contributors: carttap
Tested up to: 7.1
Tags: woocommerce, ai, product-description, openai, gemini
Requires at least: 7.0
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Generate SEO-friendly WooCommerce product descriptions, short descriptions, and bullet points using WordPress AI.


== Description ==

CartTap adds a "CartTap AI Writer" panel to the WooCommerce product editing screen. Enter your keywords and product highlights, choose a writing tone, and generate product copy without leaving the product editor.

Each generation returns:

* A full product description
* A short product description
* Exactly three SEO bullet points

You review the generated content in a preview, then insert each part into the editor with its own button. CartTap never saves your product for you and never silently overwrites existing content.

**Built on the WordPress AI Client.** CartTap uses the AI Client that ships with WordPress 7.0. You connect your own AI provider (Google Gemini, OpenAI or Anthropic) once, under Settings → Connectors, and WordPress handles the API key and every request. CartTap does not include AI credits, does not store API keys and does not operate its own AI generation server. Usage is billed by your AI provider according to your plan with them, so you may incur charges. See the Privacy and External Services sections before use.

= Editor compatibility =

CartTap adds its panel as a meta box on the classic WooCommerce product edit screen (the standard Edit Product and Add New Product screens).

The newer WooCommerce Product Block Editor does not display PHP meta boxes, and this version of CartTap does not include a dedicated integration for it. The panel is therefore not available in that editor.

Inserting content works with the Visual and Text tabs of the product description and short description editors.

= How it works =

1. Connect an AI provider under Settings → Connectors (one time).
2. Add a product title to your product.
3. Open the CartTap AI Writer panel on the product edit screen.
4. Optionally add keywords, benefits or important product details, and choose a tone.
5. Click "Generate with AI".
6. Review the preview, then insert the full description, short description or SEO bullets individually.
7. Click Update or Publish to save the product as you normally would.

== Features ==

* Generate a full product description
* Generate a short product description
* Generate exactly three SEO bullet points
* Choose from four writing tones: Professional, Persuasive, Friendly and Luxury
* Uses the WordPress AI Client: works with any text-generation provider connected to WordPress, including Google Gemini, OpenAI and Anthropic
* Bring your own API key, managed by WordPress under Settings → Connectors – no CartTap account is required
* Generate directly from the WooCommerce product editing screen
* Optional keywords and product highlights field, limited to 1,500 characters
* Separate insert buttons for the full description, short description and SEO bullets
* SEO bullets are inserted as an HTML list at the end of the full product description
* Asks for confirmation before replacing or adding to a field that already contains content
* Generated content is inserted into the editor only; nothing is saved until you save the product
* The CartTap settings page shows whether WordPress has an AI provider ready and includes a Test Connection button that runs a small live request

== AI Providers ==

CartTap does not connect to AI providers itself. It sends requests through the WordPress AI Client, which uses the provider you connected under Settings → Connectors. The featured connectors in WordPress 7.0 are:

* **Google Gemini** – requires an API key from your own Google account.
* **OpenAI** – requires an API key from your own OpenAI account.
* **Anthropic** – requires an API key from your own Anthropic account.

Other providers that integrate with the WordPress AI Client should also work. Which provider and model answer a request is decided by WordPress.

CartTap is not affiliated with, endorsed by or sponsored by Google, OpenAI or Anthropic. Charges, usage limits, availability and data handling are controlled by the provider you connect. Please review that provider's terms and privacy information (linked under External Services) before entering an API key.

== Installation ==

1. Make sure WordPress 7.0 or newer and WooCommerce are installed and active.
2. Install CartTap from the Plugins → Add New screen in your WordPress admin, or upload the plugin folder to the `/wp-content/plugins/` directory.
3. Activate the plugin through the Plugins screen.
4. Go to Settings → Connectors and add an API key for Google Gemini, OpenAI or Anthropic.
5. Go to WooCommerce → CartTap AI to confirm the connection status. You can use the Test Connection button to run a small live request.
6. Edit or add a product and use the CartTap AI Writer panel to generate content.

== Frequently Asked Questions ==

= Do I need my own API key? =

Yes. CartTap does not provide AI access. You must connect your own provider (Google Gemini, OpenAI or Anthropic) under Settings → Connectors. WordPress stores the key; CartTap never sees it.

= Which WordPress version do I need? =

WordPress 7.0 or newer, because CartTap uses the AI Client built into WordPress 7.0.

= Will I be charged for using CartTap? =

CartTap does not charge you for generation requests. Your AI provider may charge you for the API usage that CartTap requests on your behalf, depending on your account and plan. Check your provider's pricing and usage limits before use.

= Which AI providers are supported? =

Any text-generation provider connected to the WordPress AI Client. WordPress 7.0 features Google Gemini, OpenAI and Anthropic connectors.

= The CartTap settings page says "Not connected". What do I do? =

Open Settings → Connectors, add an API key for a provider, then reload the CartTap settings page. If it says AI is disabled, AI features have been turned off for your site by a setting or another plugin.

= What does CartTap generate? =

For each request CartTap generates a full product description, a short product description and exactly three SEO bullet points. If the provider's response does not contain all of these, CartTap shows an error instead of inserting partial results.

= What writing tones are available? =

Professional, Persuasive, Friendly and Luxury.

= Does it work with the new WooCommerce Product Block Editor? =

No. This version adds its panel to the classic WooCommerce product edit screen only. The Product Block Editor does not support PHP meta boxes, and CartTap does not yet include a dedicated integration for it.

= Will CartTap overwrite my existing product descriptions? =

Not without asking. If the field you are inserting into already has content, CartTap asks for confirmation first. SEO bullets are added to the end of the full description rather than replacing it.

= Does CartTap save the generated content automatically? =

No. Generated content is only placed in the editor when you click an insert button. It is saved with the product when you click Update or Publish.

= Where do the SEO bullet points go? =

They are inserted as an HTML list at the end of the full product description.

= Should I review the generated content? =

Yes. AI-generated text can contain mistakes or claims that do not match your product. You are responsible for checking and editing all content before you publish it.

= Is my data sent outside my website? =

Yes, when you click "Generate with AI" (or use Test Connection). Data is sent through the WordPress AI Client to the AI provider connected to your site. See the Privacy and External Services sections for details.

== Privacy ==

CartTap sends data to a third-party AI provider only when you ask it to: when you click "Generate with AI" in the product editor, and when you use the Test Connection button on the CartTap settings page.

**What is sent when you generate content**

* The product title
* Any keywords or product highlights you type into the CartTap panel
* The writing tone you selected, which is used to build the instructions sent to the provider

CartTap does not send customer, order or store user data as part of a generation request. Test Connection sends a short fixed test prompt that contains no store or product data.

**Where the data goes**

CartTap passes each request to the WordPress AI Client, which sends it from your web server to the provider connected under Settings → Connectors (for example Google, OpenAI or Anthropic). CartTap does not operate its own AI generation server. Data does leave your website when you use CartTap, so please do not enter confidential or personal information into the keywords and highlights field.

**API keys**

CartTap does not store, read, display or transmit API keys. Keys are entered under Settings → Connectors and are stored and used by WordPress core, which can also read them from an environment variable or PHP constant. Please refer to the WordPress documentation for how core stores connector credentials.

**Generated content**

The CartTap panel does not store generated content on its own. Content is stored only when you insert it into a product field and save the product.

**How providers handle your data**

What the provider does with submitted data is governed by your agreement with that provider, which can differ by plan. For example, Google's Gemini API terms describe different data-use rules for unpaid and paid services, and OpenAI states that its privacy policy does not cover content processed through its API, which is governed by its customer agreements. Please read the links under External Services for the current terms.

If your store is subject to privacy laws, you are responsible for deciding whether using a third-party AI provider is appropriate for your content and for updating your own privacy policy if needed.

== External Services ==

CartTap does not make requests to AI providers by itself. It uses the WordPress AI Client that is part of WordPress 7.0. No external AI request is made until you connect a provider under Settings → Connectors and ask CartTap to generate content or test the connection. The provider that receives the request is the one WordPress selects from your connected providers, so the sections below apply to the provider you connected.

= Google Gemini API =

Used when Google Gemini is the connected provider.

* What it is used for: generating the full product description, short product description and three SEO bullet points.
* What is sent: the product title, any keywords and product highlights you entered, and the selected writing tone, together with the API key that WordPress holds for authentication.
* When it is sent: when you click "Generate with AI" or use Test Connection.
* Google Privacy Policy: https://policies.google.com/privacy
* Gemini API Additional Terms of Service: https://ai.google.dev/gemini-api/terms

= OpenAI API =

Used when OpenAI is the connected provider.

* What it is used for: generating the full product description, short product description and three SEO bullet points.
* What is sent: the product title, any keywords and product highlights you entered, and the selected writing tone, together with the API key that WordPress holds for authentication.
* When it is sent: when you click "Generate with AI" or use Test Connection.
* OpenAI Privacy Policy: https://openai.com/policies/privacy-policy/
* OpenAI Services Agreement (governs API use): https://openai.com/policies/services-agreement/

= Anthropic API =

Used when Anthropic is the connected provider.

* What it is used for: generating the full product description, short product description and three SEO bullet points.
* What is sent: the product title, any keywords and product highlights you entered, and the selected writing tone, together with the API key that WordPress holds for authentication.
* When it is sent: when you click "Generate with AI" or use Test Connection.
* Anthropic Privacy Policy: https://www.anthropic.com/legal/privacy
* Anthropic Commercial Terms of Service (governs API use): https://www.anthropic.com/legal/commercial-terms

CartTap does not operate its own AI generation server.

== Screenshots ==

1. The CartTap settings page, showing the WordPress AI Client connection status, the link to Settings → Connectors and the Test Connection button.
2. The CartTap AI Writer panel on the WooCommerce product edit screen.
3. Generated full description, short description and SEO bullet points, each with its own insert button.

== Changelog ==

= 1.0.0 =
* Initial release.