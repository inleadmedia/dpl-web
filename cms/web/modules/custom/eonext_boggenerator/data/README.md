# Litteraturfinder HTML

Copy your prototype here as **`litteraturfinder.html`** (overwrite the placeholder).

If your prototype has a separate stylesheet, also copy it as **`litteraturfinder.css`** in this folder (it is injected after the module CSS).

**Why styles disappear:** Drupal does not serve your Desktop file automatically. The module loads `css/litteraturfinder.css` plus any `<style>` / `litteraturfinder.css` from this folder. Class names in your HTML must match, or the prototype CSS must target your markup.

From your machine:

```bash
cp "/Users/dinu/Desktop/litteraturfinder (1).html" \
  cms/web/modules/custom/eonext_boggenerator/data/litteraturfinder.html
```

Then run `drush cr`.

The module strips `<script>` tags and uses Drupal JS for FBI search. Keep:

- `data-eonext-boggenerator` on the page root (or it will be added automatically)
- `data-lf-results` on the book list container
- `data-lf-chip` / `data-chip-value` on mood chips (optional — add if missing)
- `data-lf-slider="stemning"` (etc.) on range inputs
- `data-lf-material` on Bog / E-bog / Lydbog checkboxes

If your file uses different hooks, tell us and we align `litteraturfinder.js`.