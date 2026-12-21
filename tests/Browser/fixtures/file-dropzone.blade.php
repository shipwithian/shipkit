<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>File drop zone</title>
        <script>
            document.documentElement.classList.toggle('dark', matchMedia('(prefers-color-scheme: dark)').matches);
        </script>
        @viteReactRefresh
        @vite(['resources/css/app.css', 'tests/Browser/fixtures/file-dropzone.tsx'])
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
