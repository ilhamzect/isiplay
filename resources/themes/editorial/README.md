# Editorial

Default storefront theme of Isiplay (ships in `resources/themes/editorial`, can't
be deleted). Same look as the admin's Editorial theme: ink on white, pill
controls, Inter + Unbounded (bundled in `public/vendor/editorial-fonts`).

It replaces the layout (header, footer, search), the homepage and its section
views, and the game card. Every other page keeps the built-in Legacy markup;
`assets/css/editorial.css` restyles it (it also resets the Legacy colour
variables, so "Tampilan Toko" colours don't apply while this theme is active).
