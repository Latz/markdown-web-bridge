<?php
/**
 * Testfälle für den HTML→Markdown-Konverter (von test-converter.php und integration.php genutzt).
 */

$cases = array(
	'<h2>Titel</h2><p>Ein <strong>fetter</strong> und <em>kursiver</em> <a href="https://a.b/">Link</a>.</p>' => "## Titel\n\nEin **fetter** und *kursiver* [Link](https://a.b/).",
	'<ul><li>eins</li><li>zwei</li></ul>'                                                                   => "- eins\n- zwei",
	'<ol><li>a</li><li>b</li></ol>'                                                                          => "1. a\n2. b",
	'<ul><li>a<ol><li>x</li><li>y</li></ol></li><li>b</li></ul>'                                            => "- a\n  1. x\n  2. y\n- b",
	'<ol><li>a<ul><li>x<ul><li>tief</li></ul></li></ul></li><li>b</li></ol>'                                => "1. a\n   - x\n     - tief\n2. b",
	'<blockquote><p>Zitat</p></blockquote>'                                                                  => '> Zitat',
	'<pre><code>x = 1</code></pre>'                                                                         => "```\nx = 1\n```",
	'<table><tr><th>A</th><th>B</th></tr><tr><td>1</td><td>2|3</td></tr></table>'                          => "| A | B |\n| --- | --- |\n| 1 | 2\\|3 |",
	'<figure><iframe src="https://youtu.be/x"></iframe></figure>'                                           => '[https://youtu.be/x](https://youtu.be/x)',
	'<pre><code class="language-php">$a = 1;</code></pre>'                                                   => "```php\n\$a = 1;\n```",
	'<pre class="wp-block-code language-js"><code>let a;</code></pre>'                                    => "```js\nlet a;\n```",
	'<pre class="lang-sh">ls</pre>'                                                                        => "```sh\nls\n```",
	'<figure class="wp-block-embed"><div class="wp-block-embed__wrapper">
https://example.org/v/1
</div></figure>'                                                                                            => '[https://example.org/v/1](https://example.org/v/1)',
	'<figure class="wp-block-embed"><div class="wp-block-embed__wrapper">https://example.org/v/1</div><figcaption>Cap</figcaption></figure>' => "[https://example.org/v/1](https://example.org/v/1)\n\n*Cap*",
	'<div>Text mit https://example.org im Satz</div>'                                                       => 'Text mit https://example.org im Satz',
	'<p>ein <del>alter</del> Text</p>'                                                                       => 'ein ~~alter~~ Text',
	'<figure><img src="a.png" alt="B"><figcaption>Unterschrift</figcaption></figure>'                       => "![B](a.png)\n*Unterschrift*",
	'<p><img src="a.png" alt="Bild"></p>'                                                                  => '![Bild](a.png)',
);

// Markdown special characters in plain text are escaped.
$cases += array(
	'<p>2 * 3 = 6 and [x]</p>'                    => '2 \\* 3 = 6 and \\[x\\]',
	'<p>snake_case and _lead and trail_</p>'      => 'snake_case and \\_lead and trail\\_',
	'<p># not a heading</p>'                      => '\\# not a heading',
	'<p>1. not a list</p>'                        => '1\\. not a list',
	'<p>a <b>b</b> # mid</p>'                     => 'a **b** # mid',
	'<p>use `x` &lt;div&gt; ~y~</p>'              => 'use \\`x\\` \\<div> \\~y\\~',
	'<div>https://example.org/~user/a_b</div>'    => '[https://example.org/~user/a_b](https://example.org/~user/a_b)',
);

// Extended elements: lazy images, picture, media, definition lists, details, sup/sub, titles, colspan, backticks.
$cases += array(
	'<img data-src="lazy.png" src="data:image/gif;base64,R0lGOD" alt="L">'                                    => '![L](lazy.png)',
	'<img srcset="a.png 1x, b.png 2x" alt="S">'                                                                => '![S](a.png)',
	'<picture><source srcset="x.webp" type="image/webp"><img src="x.png" alt="P"></picture>'                  => '![P](x.png)',
	'<img src="a.png" alt="T" title="Der &quot;Titel&quot;">'                                                  => '![T](a.png "Der \"Titel\"")',
	'<a href="https://a.b/" title="Hinweis">x</a>'                                                             => '[x](https://a.b/ "Hinweis")',
	'<video src="v.mp4" controls></video>'                                                                     => '[v.mp4](v.mp4)',
	'<audio controls><source src="a.mp3" type="audio/mpeg"></audio>'                                           => '[a.mp3](a.mp3)',
	'<dl><dt>Begriff</dt><dd>Erklärung</dd><dt>Zwei</dt><dd>Mehr</dd></dl>'                                    => "**Begriff**  \nErklärung\n\n**Zwei**  \nMehr",
	'<details><summary>Titel</summary><p>Inhalt</p></details>'                                                 => "**Titel**\n\nInhalt",
	'<p>E = mc<sup>2</sup> und H<sub>2</sub>O</p>'                                                             => 'E = mc<sup>2</sup> und H<sub>2</sub>O',
	'<table><tr><th colspan="2">Kopf</th></tr><tr><td>a</td><td>b</td></tr></table>'                           => "| Kopf |  |\n| --- | --- |\n| a | b |",
	'<p>Code: <code>a ` b</code> und <code>`x`</code></p>'                                                    => 'Code: ``a ` b`` und `` `x` ``',
	"<pre><code>```\nx\n```</code></pre>"                                                                      => "````\n```\nx\n```\n````",
);

// Edge elements: sectioning blocks, anchors without href, dropped elements, caption, kbd/q/cite, embeds, form labels.
$cases += array(
	'<section>eins</section><section>zwei</section>'                                                          => "eins\n\nzwei",
	'<article><header>Kopf</header><p>Text</p><footer>Fuß</footer></article>'                                 => "Kopf\n\nText\n\nFuß",
	'<address>Straße 1<br>Ort</address><p>x</p>'                                                              => "Straße 1  \nOrt\n\nx",
	'<p><a name="x">Anker</a> und <a href="">leer</a></p>'                                                    => 'Anker und leer',
	'<img data-src="lazy.png" src="data:image/gif;base64,R0lGOD" alt="L"><noscript><img src="lazy.png" alt="L"></noscript>' => '![L](lazy.png)',
	'<p>A<svg><title>I</title><path d="M0"/></svg>B</p>'                                                      => 'AB',
	'<p>A<template><b>t</b></template>B<select><option>o</option></select><textarea>t</textarea>C</p>'        => 'ABC',
	'<table><caption>Titel</caption><thead><tr><th>A</th></tr></thead><tbody><tr><td>1</td></tr></tbody></table>' => "**Titel**\n\n| A |\n| --- |\n| 1 |",
	'<table><caption>Nur Titel</caption></table>'                                                             => '',
	'<p>Drücke <kbd>Ctrl</kbd> und <samp>ok</samp> <var>x</var></p>'                                          => 'Drücke `Ctrl` und `ok` `x`',
	'<p><q>zitat</q> <cite>quelle</cite></p>'                                                                 => '"zitat" *quelle*',
	'<p>Am <time datetime="2026-01-01">1. Jan</time> ok</p>'                                                  => 'Am 1. Jan ok',
	'<p><time datetime="2026-01-01">1. Jan</time> hier</p>'                                                   => '1\. Jan hier',
	'<p><b># fett</b> und <b># mitten</b></p>'                                                                => '**\# fett** und **# mitten**',
	'<object data="x.swf"></object><embed src="y.swf">'                                                       => "[x.swf](x.swf)\n\n[y.swf](y.swf)",
	'<form><label>Name</label><input type="text"><button>Senden</button></form>'                              => "Name\n\nSenden",
);

// Whitespace between inline siblings, mixed content, links/images without target, list start, cell line breaks.
$cases += array(
	'<h2>Titel <em>kursiv</em> <a href="https://a.b/">link</a></h2>'                                           => '## Titel *kursiv* [link](https://a.b/)',
	'<em>a</em> <b>b</b>'                                                                                       => '*a* **b**',
	'<p><a href="/x">l</a> <a href="/y">m</a></p>'                                                              => '[l](/x) [m](/y)',
	'<p>a<strong> b </strong>c</p>'                                                                             => 'a **b** c',
	'<p>a<em> </em>b</p>'                                                                                       => 'a b',
	'<div>Text<p>Absatz</p></div>'                                                                              => "Text\n\nAbsatz",
	'<ul><li>a<pre>x</pre></li></ul>'                                                                           => "- a\n\n  ```\n  x\n  ```",
	'<table><tr><th>A</th></tr><tr><td><ul><li>x</li><li>y</li></ul></td></tr></table>'                         => "| A |\n| --- |\n| - x<br>- y |",
	'<table><tr><th>A</th></tr><tr><td><p>a</p><p>b</p></td></tr></table>'                                      => "| A |\n| --- |\n| a<br>b |",
	'<a href="javascript:alert(1)">js</a> <a href="VBScript:x">vb</a>'                                          => 'js vb',
	'<p>a<img>b</p>'                                                                                            => 'ab',
	'<ol start="3"><li>x</li><li>y</li></ol>'                                                                   => "3. x\n4. y",
	'<menu><li>m1</li></menu>'                                                                                  => '- m1',
	'<hgroup><h1>t</h1><p>sub</p></hgroup>'                                                                     => "# t\n\nsub",
	'<title>T</title><p>x</p>'                                                                                  => 'x',
);

// Tables: rowspan, headerless tables, alignment, ragged rows, nested/layout tables, tfoot order, thead with td.
$cases += array(
	'<table><tr><th>A</th><th>B</th></tr><tr><td rowspan="2">1</td><td>2</td></tr><tr><td>3</td></tr></table>' => "| A | B |\n| --- | --- |\n| 1 | 2 |\n|  | 3 |",
	'<table><tr><th>A</th><th>B</th><th>C</th></tr><tr><td>1</td><td rowspan="2">2</td><td>3</td></tr><tr><td>4</td><td>5</td></tr></table>' => "| A | B | C |\n| --- | --- | --- |\n| 1 | 2 | 3 |\n| 4 |  | 5 |",
	'<table><tr><th>A</th><th>B</th></tr><tr><td>1</td><td rowspan="2">2</td></tr><tr><td>3</td></tr></table>' => "| A | B |\n| --- | --- |\n| 1 | 2 |\n| 3 |  |",
	'<table><tr><td>a</td><td>b</td></tr><tr><td>c</td><td>d</td></tr></table>'                                  => "|  |  |\n| --- | --- |\n| a | b |\n| c | d |",
	'<table><tr><th>Name</th><td>Max</td></tr><tr><th>Alter</th><td>3</td></tr></table>'                          => "|  |  |\n| --- | --- |\n| Name | Max |\n| Alter | 3 |",
	'<table><thead><tr><td>A</td></tr></thead><tbody><tr><td>1</td></tr></tbody></table>'                         => "| A |\n| --- |\n| 1 |",
	'<table><tr><th align="right">A</th><th style="text-align: center">B</th><th class="x has-text-align-left">C</th><th>D</th></tr><tr><td>1</td><td>2</td><td>3</td><td>4</td></tr></table>' => "| A | B | C | D |\n| ---: | :---: | :--- | --- |\n| 1 | 2 | 3 | 4 |",
	'<table><tr><td style="text-align:right">1</td><td>2</td></tr></table>'                                     => "|  |  |\n| ---: | --- |\n| 1 | 2 |",
	'<table><tr><th>A</th><th>B</th><th>C</th></tr><tr><td>1</td></tr></table>'                                   => "| A | B | C |\n| --- | --- | --- |\n| 1 |  |  |",
	'<table><tfoot><tr><td>F</td></tr></tfoot><tbody><tr><td>1</td></tr></tbody><thead><tr><th>H</th></tr></thead></table>' => "| H |\n| --- |\n| 1 |\n| F |",
	'<table><tr><th>A</th></tr><tr><td><table><tr><td>i</td></tr></table></td></tr></table>'                     => "A\n\n|  |\n| --- |\n| i |",
	'<table><tr><td><h2>Titel</h2><p>Text</p></td><td><img src="a.png" alt="x"></td></tr></table>'                 => "## Titel\n\nText\n\n![x](a.png)",
	'<table><caption>C</caption><tr><td><pre>code</pre></td></tr></table>'                                       => "**C**\n\n```\ncode\n```",
	'<figure class="wp-block-table"><table><thead><tr><th>A</th></tr></thead><tbody><tr><td>1</td></tr></tbody></table><figcaption>Cap</figcaption></figure>' => "| A |\n| --- |\n| 1 |\n\n*Cap*",
	'<table><tr><th>A</th></tr><tr><td>x<br>y</td></tr><tr><td><ul><li>p</li><li>q</li></ul></td></tr></table>'    => "| A |\n| --- |\n| x<br>y |\n| - p<br>- q |",
);

// Quotes: cite attribute as source, empty quotes, script URLs.
$cases += array(
	'<blockquote cite="https://q.de/x"><p>Zitat</p></blockquote>'                                               => "> Zitat\n> \n> — [https://q.de/x](https://q.de/x)",
	'<blockquote cite="https://q.de/x"><p>Z</p><cite><a href="https://q.de/x">Q</a></cite></blockquote>'          => "> Z\n> \n> *[Q](https://q.de/x)*",
	'<blockquote cite="javascript:alert(1)"><p>Zitat</p></blockquote>'                                           => '> Zitat',
	'<blockquote></blockquote><p>x</p>'                                                                          => 'x',
	'<blockquote> <p></p> </blockquote>'                                                                         => '',
	'<p>Er <q cite="https://q.de">hallo</q> ging</p>'                                                           => 'Er ["hallo"](https://q.de) ging',
	'<p><q cite="javascript:x">hallo</q></p>'                                                                    => '"hallo"',
);

// Lists: task lists, empty items, lists directly inside lists, mixed content, <li value>, numbering width.
$cases += array(
	'<ul><li><input type="checkbox" checked> erledigt</li><li><input type="checkbox"> offen</li></ul>'          => "- [x] erledigt\n- [ ] offen",
	'<ul><li><input type="text"> Feld</li></ul>'                                                                => '- Feld',
	'<ul><li></li><li>b</li></ul>'                                                                              => '- b',
	'<ol><li></li><li>a</li><li>b</li></ol>'                                                                    => "1. a\n2. b",
	'<ul></ul><p>x</p>'                                                                                         => 'x',
	'<ul><li>a</li><ul><li>b</li></ul></ul>'                                                                    => "- a\n  - b",
	'<div>Intro<ul><li>a</li></ul>Ende</div>'                                                                   => "Intro\n\n- a\n\nEnde",
	'<ol><li value="7">a</li><li>b</li></ol>'                                                                   => "7. a\n8. b",
	'<ol start="9"><li>a<ul><li>x</li></ul></li><li>b<ul><li>y</li></ul></li></ol>'                              => "9. a\n   - x\n10. b\n    - y",
	'<ul><li># x</li><li>1. y</li></ul>'                                                                        => "- \\# x\n- 1\\. y",
	'<ul><li>a<blockquote><p>z</p></blockquote></li></ul>'                                                      => "- a\n\n  > z",
);

// Robustness: <br> in code, URL destinations, nested emphasis, one-line headings/links, NBSP, line starts after <br>, alt text.
$cases += array(
	'<pre>zeile1<br>zeile2<br/>zeile3</pre>'                                                                   => "```\nzeile1\nzeile2\nzeile3\n```",
	'<pre><code class="language-sh">a<br>b</code></pre>'                                                           => "```sh\na\nb\n```",
	'<a href="https://de.wikipedia.org/wiki/Foo_(bar)">w</a>'                                                   => '[w](https://de.wikipedia.org/wiki/Foo_(bar))',
	'<a href="https://x.de/a_(b">u</a> <a href="https://x.de/a)b">v</a>'                                         => '[u](https://x.de/a_%28b) [v](https://x.de/a%29b)',
	'<a href="https://x.de/a b/c.html">l</a> <img src="https://x.de/my pic.png" alt="p">'                       => '[l](https://x.de/a%20b/c.html) ![p](https://x.de/my%20pic.png)',
	'<a href=" https://x.de/a ">l</a>'                                                                         => '[l](https://x.de/a)',
	"<a href=\"https://x.de/a\nb\">l</a>"                                                                        => '[l](https://x.de/a%0Ab)',
	'<p><strong><b>x</b></strong> <em><i>y</i></em> <b><strong>z</strong></b></p>'                              => '**x** *y* **z**',
	'<p><strong><em>x</em></strong> <em><strong>y</strong></em></p>'                                            => '***x*** ***y***',
	"<h2>Zeile1<br>Zeile2</h2>"                                                                                 => '## Zeile1 Zeile2',
	'<h2></h2><h3> </h3><p>x</p>'                                                                               => 'x',
	'<h2><p>a</p></h2>'                                                                                         => 'a',
	'<a href="https://x.de/"><div>Karte</div><p>Text</p></a>'                                                   => '[Karte Text](https://x.de/)',
	'<a href="https://x.de/"><h2>Titel</h2></a>'                                                                => '[Titel](https://x.de/)',
	'<p>a&nbsp;b&nbsp;&nbsp;c</p><p>&nbsp;</p><p>x</p>'                                                         => "a b c\n\nx",
	'<p><b>a</b>&nbsp;<i>b</i></p>'                                                                             => '**a** *b*',
	'<p>a<br>- b<br>1. c<br>===<br>d</p>'                                                                      => "a  \n\\- b  \n1\\. c  \n\\===  \nd",
	'<p>a<br>#tag</p>'                                                                                          => "a  \n\\#tag",
	'<img src="a.png" alt="Bild [1] und ]">'                                                                    => '![Bild \[1\] und \]](a.png)',
	"<img src=\"a.png\" alt=\"Zeile1\nZeile2\">"                                                                => '![Zeile1 Zeile2](a.png)',
	'<img src="a.png" alt="C:\dir">'                                                                            => '![C:\\\\dir](a.png)',
);

$cases += array(
	'<p>a<script>x()</script><style>p{}</style>b</p>'      => 'ab',
	'<p>a<!-- Kommentar -->b</p>'                          => 'ab',
	'<pre><code lang="rust">fn x() {}</code></pre>'      => "```rust\nfn x() {}\n```",
	'<table></table>'                                      => '',
	'<p>a<br>b</p>'                                        => "a  \nb",
	'<hr>'                                                 => '---',
	'<p>Nutze <code>x()</code> hier</p>'                   => 'Nutze `x()` hier',
	'<figure><iframe></iframe></figure>'                   => '',
);
$cases += array(
	'<h1>a</h1><h2>b</h2><h3>c</h3><h4>d</h4><h5>e</h5><h6>f</h6>'                    => "# a\n\n## b\n\n### c\n\n#### d\n\n##### e\n\n###### f",
	'<p>a</p><p>b</p>'                                                                => "a\n\nb",
	'<p><b>x</b> <i>y</i> <s>z</s> <strike>w</strike> <strong>v</strong></p>'        => '**x** *y* ~~z~~ ~~w~~ **v**',
	'<p><em>e</em> <del>d</del></p>'                                                   => '*e* ~~d~~',
	'<blockquote>q</blockquote><p>x</p>'                                              => "> q\n\nx",
	'<table><tr><th>A</th><th>B</th></tr><tr><td>1</td><td>2</td></tr></table><p>x</p>' => "| A | B |\n| --- | --- |\n| 1 | 2 |\n\nx",
	'<table><tr><th>A</th><th>B</th></tr><tr><td>x</td></tr><tr><td>y</td></tr></table>' => "| A | B |\n| --- | --- |\n| x |  |\n| y |  |",
	'<table><tr><td> a </td></tr></table>'                                             => "|  |\n| --- |\n| a |",
	'<div>a</div><div>b</div>'                                                         => "a\n\nb",
	'<div> <p>a</p> <p>b</p> </div>'                                                   => "a\n\nb",
	'<ul>
<li>a</li>
<li>b</li>
</ul>'                                                                                 => "- a\n- b",
	'<ul><li> a </li></ul>'                                                            => '- a',
	'<div>https://x.de/a foo</div>'                                                    => 'https://x.de/a foo',
	'<p>a</p><ul><li>x</li></ul>'                                                      => "a\n\n- x",
	'<pre><code lang="a b">x</code></pre>'                                             => "```\nx\n```",
	'<pre><code>a</code><code class="language-x">b</code></pre>'                       => "```\nab\n```",
	'<pre class="language-a"><code class="language-b">x</code></pre>'                  => "```a\nx\n```",
	"<pre>x\n\n</pre>"                                                                  => "```\nx\n```",
	// Mutation tests: separators before following content, empty rows, span/column caps, rowspan bookkeeping.
	'<dl><dt>a</dt></dl>x'                                                                 => "**a**\n\nx",
	'<details>t</details>x'                                                               => "t\n\nx",
	'<blockquote>q</blockquote>x'                                                         => "> q\n\nx",
	'<div>a</div>x'                                                                       => "a\n\nx",
	'<ul><li> </li><li>a</li></ul>'                                                       => '- a',
	'<ul><li>a</li><ul><li>b</li></ul></ul>x'                                             => "- a\n  - b\n\nx",
	'<p>a</p><ul></ul><p>b</p>'                                                           => "a\n\nb",
	'<table><tr></tr><tr><td>a</td></tr></table>'                                         => "|  |\n| --- |\n| a |",
	'<table><caption> T </caption><tr><td>a</td></tr></table>'                            => "**T**\n\n|  |\n| --- |\n| a |",
	'<table><tr><td style="TEXT-ALIGN:right">1</td></tr></table>'                          => "|  |\n| ---: |\n| 1 |",
	'<table><tr>' . str_repeat( '<td>x</td>', 101 ) . '</tr></table>'                      => '|' . str_repeat( '  |', 100 ) . "\n|" . str_repeat( ' --- |', 100 ) . "\n|" . str_repeat( ' x |', 100 ),
	'<table><tr><td colspan="200">x</td></tr></table>'                                     => '|' . str_repeat( '  |', 100 ) . "\n|" . str_repeat( ' --- |', 100 ) . "\n| x |" . str_repeat( '  |', 99 ),
	'<table><tr><td>a</td><td rowspan="2">b</td></tr><tr><td>c</td></tr><tr><td>d</td><td>e</td></tr></table>' => "|  |  |\n| --- | --- |\n| a | b |\n| c |  |\n| d | e |",
	'<table><tr><td rowspan="2">a</td><td>b</td></tr><tr><td>c</td></tr><tr><td>d</td><td>e</td></tr></table>' => "|  |  |\n| --- | --- |\n| a | b |\n|  | c |\n| d | e |",
	'<table><tr><td rowspan="3">a</td><td>b</td></tr><tr><td>c</td></tr><tr><td>d</td></tr></table>' => "|  |  |\n| --- | --- |\n| a | b |\n|  | c |\n|  | d |",
	'<table><tr><td><h2>T</h2></td><td> </td><td> x </td></tr></table>y'                   => "## T\n\nx\n\ny",
	'<p>x <a href="https://a.b/">- y</a></p>'                                              => 'x [- y](https://a.b/)',
	'<code>`a</code>'                                                                     => '`` `a ``',
	'<a href="https://a.b/" title=" T ">x</a>'                                            => '[x](https://a.b/ "T")',
	'<p>a<strong> </strong>b</p>'                                                         => 'a b',
	'<strong><p>a</p><p>b</p></strong>'                                                   => "**a\n\nb**",
	// Mutation tests: non-numeric attributes, anchored patterns, media sources.
	'<table><tr><td colspan="abc">a</td><td>b</td></tr></table>'                          => "|  |  |\n| --- | --- |\n| a | b |",
	'<table><tr><td rowspan="abc">a</td></tr><tr><td>b</td></tr></table>'                 => "|  |\n| --- |\n| a |\n| b |",
	'<ol start="abc"><li>a</li></ol>'                                                     => '1. a',
	'<ol><li value="abc">a</li></ol>'                                                     => '1. a',
	'<table><tr>' . str_repeat( '<td>x</td>', 99 ) . '<td colspan="5">y</td></tr></table>' => '|' . str_repeat( '  |', 100 ) . "\n|" . str_repeat( ' --- |', 100 ) . "\n|" . str_repeat( ' x |', 99 ) . ' y |',
	'<strong>a <b>x</b></strong>'                                                         => '**a **x****',
	'<strong><b>x</b> y</strong>'                                                         => '****x** y**',
	'<strong><b>a</b><br><b>b</b></strong>'                                               => "**a**  \n**b**",
	'<em>a <i>x</i></em>'                                                                 => '*a *x**',
	'<em><i>x</i> y</em>'                                                                 => '**x* y*',
	'<em><i>a</i><br><i>b</i></em>'                                                       => "*a*  \n*b*",
	'<p>a<kbd><b> </b></kbd>b</p>'                                                        => 'ab',
	'<img src="data:image/gif;base64,x" data-src="a.png">'                                => '![](a.png)',
	'<img src="a.png" data-src="b.png">'                                                  => '![](a.png)',
	'<img src="data:x">'                                                                  => '![](data:x)',
	'<img srcset=" a.png 1x, b.png 2x ">'                                                 => '![](a.png)',
	'<img src="a.png" alt=" x ">'                                                         => '![x](a.png)',
	'<img src=" a.png ">'                                                                 => '![](a.png)',
	'<a href="https://a.b/?u=javascript:1">x</a>'                                         => '[x](https://a.b/?u=javascript:1)',
	'<pre>a</pre>x'                                                                       => "```\na\n```\n\nx",
);

$rel = array(
	'<a href="/x">a</a>'              => '[a](https://s.de/x)',
	'<a href="y.png">a</a>'           => '[a](https://s.de/blog/post/y.png)',
	'<a href="../z?q=1#h">a</a>'      => '[a](https://s.de/blog/z?q=1#h)',
	'<img src="//cdn.de/i.png">'      => '![](https://cdn.de/i.png)',
	'<a href="#top">a</a>'            => '[a](#top)',
	'<a href="mailto:a@b.de">a</a>'   => '[a](mailto:a@b.de)',
	'<a href="https://o.de/">a</a>'   => '[a](https://o.de/)',
);

return array( $cases, $rel );
