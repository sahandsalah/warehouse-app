<?php

/*
| Kurdish (Sorani) validation messages for the rules this app uses.
| Rules not listed here fall back to English (config app.fallback_locale).
| Wording should be reviewed by a native speaker.
*/

return [
    'accepted' => 'دەبێت :attribute پەسەند بکرێت.',
    'alpha_dash' => ':attribute تەنها دەتوانێت پیت، ژمارە، - و _ لەخۆبگرێت.',
    'array' => ':attribute دەبێت لیست بێت.',
    'before_or_equal' => ':attribute دەبێت :date یان پێشتر بێت.',
    'between' => [
        'numeric' => ':attribute دەبێت لە نێوان :min و :max بێت.',
        'string' => ':attribute دەبێت لە نێوان :min و :max پیت بێت.',
    ],
    'boolean' => ':attribute دەبێت بەڵێ یان نەخێر بێت.',
    'confirmed' => 'دووبارەکردنەوەی :attribute یەکناگرێتەوە.',
    'current_password' => 'وشەی نهێنی هەڵەیە.',
    'date' => ':attribute بەروارێکی دروست نییە.',
    'decimal' => ':attribute دەبێت :decimal ژمارەی دەیی هەبێت.',
    'different' => ':attribute و :other دەبێت جیاواز بن.',
    'enum' => ':attribute هەڵبژێردراو دروست نییە.',
    'exists' => ':attribute هەڵبژێردراو دروست نییە.',
    'file' => ':attribute دەبێت فایل بێت.',
    'gt' => [
        'numeric' => ':attribute دەبێت لە :value گەورەتر بێت.',
    ],
    'image' => ':attribute دەبێت وێنە بێت.',
    'in' => ':attribute هەڵبژێردراو دروست نییە.',
    'integer' => ':attribute دەبێت ژمارەی تەواو بێت.',
    'max' => [
        'file' => ':attribute نابێت لە :max کیلۆبایت گەورەتر بێت.',
        'numeric' => ':attribute نابێت لە :max زیاتر بێت.',
        'string' => ':attribute نابێت لە :max پیت زیاتر بێت.',
    ],
    'mimes' => ':attribute دەبێت فایلی جۆری :values بێت.',
    'min' => [
        'numeric' => ':attribute دەبێت لانیکەم :min بێت.',
        'string' => ':attribute دەبێت لانیکەم :min پیت بێت.',
    ],
    'numeric' => ':attribute دەبێت ژمارە بێت.',
    'password' => [
        'letters' => ':attribute دەبێت لانیکەم یەک پیتی تێدابێت.',
        'mixed' => ':attribute دەبێت پیتی گەورە و بچووکی تێدابێت.',
        'numbers' => ':attribute دەبێت لانیکەم یەک ژمارەی تێدابێت.',
        'symbols' => ':attribute دەبێت لانیکەم یەک هێمای تێدابێت.',
        'uncompromised' => ':attribute لە دزەکردنێکی زانیاریدا دەرکەوتووە. تکایە یەکێکی تر هەڵبژێرە.',
    ],
    'required' => 'خانەی :attribute پێویستە.',
    'required_if' => 'خانەی :attribute پێویستە.',
    'string' => ':attribute دەبێت دەق بێت.',
    'unique' => 'ئەم :attribute پێشتر بەکارهاتووە.',

    'attributes' => [
        'username' => 'ناوی بەکارهێنەر',
        'password' => 'وشەی نهێنی',
        'current_password' => 'وشەی نهێنی ئێستا',
        'new_password' => 'وشەی نهێنی نوێ',
        'name' => 'ناو',
        'role' => 'ڕۆڵ',
        'language' => 'زمان',
        'unit' => 'یەکە',
    ],
];
