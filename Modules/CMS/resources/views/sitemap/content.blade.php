<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    @foreach ($links as $link)
        <url><loc>{{ $link['url'] }}</loc><lastmod>{{ $link['modified'] }}</lastmod></url>
    @endforeach
</urlset>
