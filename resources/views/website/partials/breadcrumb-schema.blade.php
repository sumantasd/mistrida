@php
    $schemaItems = [];
    foreach ($items as $index => $item) {
        $entry = [
            '@type' => 'ListItem',
            'position' => $index + 1,
            'name' => (string) $item['name'],
        ];
        if (! empty($item['url'])) {
            $entry['item'] = (string) $item['url'];
        }
        $schemaItems[] = $entry;
    }

    $breadcrumbSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => $schemaItems,
    ];
@endphp
<script type="application/ld+json">{!! json_encode($breadcrumbSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
