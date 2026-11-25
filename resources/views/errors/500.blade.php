{{-- Server error. Deliberately self-contained (no database, no built CSS) so it still shows when something is broken.
     Both languages are shown because the reader's language may not be known at this point. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Error · Warehouse</title>
    <style>
        body { margin: 0; font-family: system-ui, 'Segoe UI', Tahoma, sans-serif; background: #f1f5f9; color: #0f172a; }
        main { max-width: 28rem; margin: 0 auto; min-height: 100vh; display: flex; flex-direction: column; justify-content: center; gap: 1rem; padding: 1rem; text-align: center; }
        h1 { font-size: 1.4rem; margin: 0; }
        p { margin: 0; color: #334155; line-height: 1.6; }
        a { display: block; padding: .9rem; border-radius: .6rem; background: #0f766e; color: #fff; text-decoration: none; font-weight: 600; }
    </style>
</head>
<body>
    <main>
        <h1>Something went wrong</h1>
        <p>Your work was not lost if you saved it. Please try again in a minute. If it keeps happening, tell the Manager.</p>
        <h1 dir="rtl" lang="ckb">هەڵەیەک ڕوویدا</h1>
        <p dir="rtl" lang="ckb">ئەگەر پاشەکەوتت کردبوو، کارەکەت لەناو نەچووە. تکایە دوای خولەکێک دووبارە هەوڵ بدەرەوە. ئەگەر بەردەوام بوو، بە بەڕێوەبەر بڵێ.</p>
        <a href="/">Home · سەرەکی</a>
    </main>
</body>
</html>
