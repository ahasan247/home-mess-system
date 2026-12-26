# Install Home Mess as a mobile PWA

The application is a Laravel/MySQL website that can launch like an app from
a phone home screen. All member records remain on the server.

## Android — Chrome / Edge

1. Visit the HTTPS Home Mess website and sign in.
2. Tap the Install suggestion when the browser offers it, or open browser
   menu → Install app / Add to Home screen.
3. Launch Home Mess from the installed icon.

## iPhone and iPad — Safari

1. Visit the HTTPS Home Mess website in Safari.
2. Tap Share → Add to Home Screen → Add.
3. Launch the icon. iOS installation does not use Chrome's install prompt.

## Development HTTPS requirement

Localhost / 127.0.0.1 works for service workers during development.
A phone browsing http://192.168.x.x/... is not considered a secure context.
For normal mobile installation, use your production HTTPS domain.

## Important offline policy

- Service worker caches only public CSS, JavaScript, icons and offline.html.
- Login pages, member records, financial reports and HTML are NEVER cached.
- Every actual Meal, Bazar, Deposit and House write requires an online server.
- There are no offline drafts or background financial synchronizations.
- When disconnected, a generic offline page appears, not cached financial data.

PWA metadata is in public/manifest.webmanifest, worker in public/sw.js,
icons in public/assets/icons/, and installation UI in public/assets/js/pwa.js.
