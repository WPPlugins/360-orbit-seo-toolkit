<?php

/**
 * XSL fuer die Ansicht der Sitemaps im Browser (SPEC-seo-toolkit-sitemaps.md,
 * Abschnitt 2). Suchmaschinen ignorieren es. Liegt auf derselben Domain wie
 * die Sitemap, sonst blockiert der Browser die Umwandlung.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Wp360_Seo_Toolkit_Sitemap_Stylesheet {

	/**
	 * @param array<string, string> $text Texte (bereits uebersetzt).
	 * @return string XSL.
	 */
	public static function xsl( array $text ) {
		$t = array();
		foreach ( $text as $key => $value ) {
			$t[ $key ] = htmlspecialchars( (string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
		}

		return '<?xml version="1.0" encoding="UTF-8"?>
<xsl:stylesheet version="1.0" xmlns:xsl="http://www.w3.org/1999/XSL/Transform" xmlns:s="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1" exclude-result-prefixes="s image">
<xsl:output method="html" encoding="UTF-8" indent="yes"/>
<xsl:template match="/">
<html lang="' . $t['lang'] . '">
<head>
<meta charset="UTF-8"/>
<meta name="robots" content="noindex, follow"/>
<meta name="viewport" content="width=device-width, initial-scale=1"/>
<title>' . $t['title'] . '</title>
<style>
body{margin:0;padding:24px 16px;font:14px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;color:#1d2327;background:#f6f7f7}
main{max-width:1100px;margin:0 auto;background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:24px}
h1{margin:0 0 4px;font-size:22px}
p{margin:0 0 16px;color:#50575e}
table{width:100%;border-collapse:collapse}
th,td{padding:8px;border-bottom:1px solid #f0f0f1;text-align:left;vertical-align:top}
th{font-size:12px;text-transform:uppercase;color:#50575e}
td{overflow-wrap:anywhere}
td.n{width:90px;white-space:nowrap}
a{color:#2271b1}
</style>
</head>
<body>
<main>
<h1>' . $t['title'] . '</h1>
<xsl:choose>
<xsl:when test="s:sitemapindex">
<p>' . $t['index'] . ' <xsl:value-of select="count(s:sitemapindex/s:sitemap)"/></p>
<table>
<thead><tr><th>' . $t['sitemap'] . '</th><th>' . $t['lastmod'] . '</th></tr></thead>
<tbody>
<xsl:for-each select="s:sitemapindex/s:sitemap">
<tr><td><a href="{s:loc}"><xsl:value-of select="s:loc"/></a></td><td class="n"><xsl:value-of select="substring(s:lastmod,1,10)"/></td></tr>
</xsl:for-each>
</tbody>
</table>
</xsl:when>
<xsl:otherwise>
<p>' . $t['urls'] . ' <xsl:value-of select="count(s:urlset/s:url)"/></p>
<table>
<thead><tr><th>' . $t['url'] . '</th><th>' . $t['images'] . '</th><th>' . $t['lastmod'] . '</th></tr></thead>
<tbody>
<xsl:for-each select="s:urlset/s:url">
<tr><td><a href="{s:loc}"><xsl:value-of select="s:loc"/></a></td><td class="n"><xsl:value-of select="count(image:image)"/></td><td class="n"><xsl:value-of select="substring(s:lastmod,1,10)"/></td></tr>
</xsl:for-each>
</tbody>
</table>
</xsl:otherwise>
</xsl:choose>
<p style="margin-top:16px">' . $t['note'] . '</p>
</main>
</body>
</html>
</xsl:template>
</xsl:stylesheet>
';
	}
}
