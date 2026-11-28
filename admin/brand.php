<?php
define('ITABLOG', 1);
define('ITABLOG_ADMIN', 1);
require dirname(__DIR__) . '/app/bootstrap.php';
require ITB_APP . '/admin/layout.php';

$user = admin_guard();

$palette = [
    'Marca' => [
        ['Verde Itá', '#0F766E', 'Primária — botões, links e destaques'],
        ['Verde Itá escuro', '#0B5E58', 'Hover e faceta do símbolo'],
        ['Água', '#2DD4BF', 'Primária no tema escuro'],
        ['Âmbar', '#F59E0B', 'Acento — a “pedra” do símbolo'],
        ['Âmbar claro', '#FBBF24', 'Acento sobre fundos escuros'],
        ['Tinta', '#0E1F26', 'Secundária — rodapé e blocos de código'],
    ],
    'Neutros (pedra)' => [
        ['Papel', '#FAFAF7', 'Fundo do tema claro'],
        ['Superfície', '#FFFFFF', 'Cartões'],
        ['Areia', '#F3F2ED', 'Superfície secundária'],
        ['Borda', '#E5E3DC', 'Divisores'],
        ['Texto suave', '#6B665E', 'Legendas e metadados'],
        ['Texto', '#1C1A17', 'Texto principal'],
    ],
    'Estados' => [
        ['Sucesso', '#166534', 'Confirmações'],
        ['Alerta', '#92400E', 'Atenção'],
        ['Erro', '#B91C1C', 'Erros e ações destrutivas'],
        ['Informação', '#1E40AF', 'Avisos neutros'],
    ],
];
$assets = [
    'logo-horizontal.svg' => 'Logo horizontal', 'logo-horizontal-claro.svg' => 'Logo horizontal para fundo escuro', 'simbolo.svg' => 'Símbolo',
    'simbolo-mono.svg' => 'Símbolo monocromático',
];
$images = ['favicon.svg' => 'Favicon SVG', 'favicon.ico' => 'Favicon ICO', 'apple-touch-icon.png' => 'Ícone iOS 180 px', 'icon-512.png' => 'Ícone 512 px', 'og-default.jpg' => 'Imagem de compartilhamento 1200×630'];

admin_header('Guia da marca', 'brand', ['subtitle' => 'Identidade visual do ITABLOG: logo, cores, tipografia e componentes.']);
?>
<section class="card box brand-intro">
  <div class="brand-intro__mark"><?= brand_mark(96) ?></div>
  <div>
    <h2 class="box__title">Conceito</h2>
    <p><em>Itá</em> significa “pedra” em tupi. A marca parte dessa ideia: conteúdo sólido, lapidado com cuidado. O símbolo é um <strong>“i” cujo pingo é uma pedra lapidada</strong> em âmbar, sobre um bloco verde cortado por uma faceta diagonal — a mesma faceta que aparece nas capas geradas automaticamente.</p>
    <p class="muted">Tom de voz: claro, direto e generoso. Preferimos explicar a impressionar.</p>
  </div>
</section>

<section class="card box">
  <h2 class="box__title">Logo</h2>
  <div class="brand-logos">
    <figure class="brand-logo brand-logo--light"><span class="brand"><?= brand_logo(44) ?></span><figcaption>Horizontal — fundo claro</figcaption></figure>
    <figure class="brand-logo brand-logo--dark"><span class="brand"><?= brand_logo(44) ?></span><figcaption>Horizontal — fundo escuro</figcaption></figure>
    <figure class="brand-logo brand-logo--light"><?= brand_mark(64) ?><figcaption>Símbolo</figcaption></figure>
    <figure class="brand-logo brand-logo--light brand-logo--mono"><?= brand_mark(64, true) ?><figcaption>Monocromático</figcaption></figure>
  </div>
  <ul class="brand-rules">
    <li><?= icon('check', 16) ?> Mantenha ao redor do logo uma área livre igual à largura do pingo do “i”.</li>
    <li><?= icon('check', 16) ?> Tamanho mínimo: 24 px de altura para o símbolo e 96 px de largura para a versão horizontal.</li>
    <li><?= icon('x', 16) ?> Não distorça, não gire, não troque as cores e não aplique sombras.</li>
    <li><?= icon('x', 16) ?> Sobre fotos ou fundos coloridos, use apenas a versão monocromática.</li>
  </ul>
  <div class="row-actions row-actions--wrap">
    <?php foreach ($assets as $file => $label): ?><a class="btn btn--sm" href="<?= e(base_path() . '/assets/brand/' . $file) ?>" download><?= icon('download', 16) ?> <?= e($label) ?></a><?php endforeach; ?>
    <?php foreach ($images as $file => $label): ?><a class="btn btn--sm btn--ghost" href="<?= e(img_url($file)) ?>" download><?= icon('download', 16) ?> <?= e($label) ?></a><?php endforeach; ?>
  </div>
</section>

<section class="card box">
  <h2 class="box__title">Cores</h2>
  <?php foreach ($palette as $group => $colors): ?>
  <h3 class="brand-sub"><?= e($group) ?></h3>
  <div class="swatches">
    <?php foreach ($colors as $c):
        $onWhite = contrast_ratio($c[1], '#FFFFFF');
        $text = $onWhite >= 4.5 ? '#FFFFFF' : '#1C1A17'; ?>
    <div class="swatch">
      <div class="swatch__color" style="background:<?= e($c[1]) ?>;color:<?= $text ?>"><span>Aa</span></div>
      <strong><?= e($c[0]) ?></strong><code><?= e($c[1]) ?></code>
      <small class="muted"><?= e($c[2]) ?></small>
      <small class="muted">Contraste com branco: <?= number_format($onWhite, 1, ',', '.') ?>:1</small>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endforeach; ?>
  <p class="hint">Todas as combinações de texto usadas no site atendem ao contraste mínimo WCAG AA (4,5:1). As cores de categoria e a cor de destaque escolhida nas configurações são ajustadas automaticamente para manter esse nível nos dois temas.</p>
</section>

<section class="card box">
  <h2 class="box__title">Tipografia</h2>
  <div class="type-grid">
    <div>
      <p class="brand-sub">Títulos — Fraunces</p>
      <p class="type-display">Ideias sólidas, bem contadas.</p>
      <p class="muted">Serifada variável, pesos 500–800. Usada em títulos, citações e números de destaque.</p>
    </div>
    <div>
      <p class="brand-sub">Texto — Inter</p>
      <p class="type-body">A leitura confortável pede linhas de 60 a 75 caracteres, entrelinha de 1,75 e corpo de 18 px. É assim que os artigos do ITABLOG são compostos.</p>
      <p class="muted">Sem serifa variável, pesos 400–700. Usada em texto corrido, interface e formulários.</p>
    </div>
  </div>
  <div class="type-scale" aria-label="Escala tipográfica modular 1,25">
    <?php foreach (['5xl' => '3,05 rem', '4xl' => '2,44 rem', '3xl' => '1,95 rem', '2xl' => '1,56 rem', 'xl' => '1,25 rem', 'lg' => '1,125 rem', 'md' => '1 rem', 'sm' => '0,875 rem', 'xs' => '0,75 rem'] as $k => $size): ?>
    <div class="type-scale__row"><code>--fs-<?= $k ?></code><span style="font-size:var(--fs-<?= $k ?>)">Pedra</span><small class="muted"><?= $size ?></small></div>
    <?php endforeach; ?>
  </div>
  <p class="hint">As fontes ficam hospedadas em <code>assets/fonts/</code> (WOFF2, licença SIL Open Font License), com alternativas de sistema caso não carreguem.</p>
</section>

<section class="card box">
  <h2 class="box__title">Componentes</h2>
  <h3 class="brand-sub">Botões</h3>
  <div class="row-actions row-actions--wrap">
    <button class="btn btn--primary" type="button">Primário</button><button class="btn" type="button">Padrão</button>
    <button class="btn btn--outline" type="button">Contorno</button><button class="btn btn--ghost" type="button">Fantasma</button>
    <button class="btn btn--danger" type="button">Destrutivo</button><button class="btn btn--primary btn--sm" type="button">Pequeno</button>
    <button class="btn btn--primary" type="button" disabled>Desativado</button>
  </div>
  <h3 class="brand-sub">Selos</h3>
  <div class="row-actions row-actions--wrap">
    <span class="badge">Neutro</span><span class="badge badge--brand">Marca</span><span class="badge badge--success">Publicado</span>
    <span class="badge badge--warning">Em revisão</span><span class="badge badge--info">Agendado</span><span class="badge badge--danger">Spam</span>
  </div>
  <h3 class="brand-sub">Alertas</h3>
  <div class="alert alert--success"><?= icon('check', 18) ?><div>Tudo certo: as alterações foram salvas.</div></div>
  <div class="alert alert--warning"><?= icon('alert', 18) ?><div>Atenção: este post ainda não tem imagem de capa.</div></div>
  <div class="alert alert--danger"><?= icon('alert', 18) ?><div>Não foi possível concluir a operação.</div></div>
  <h3 class="brand-sub">Campos</h3>
  <div class="field-row">
    <div class="field"><label class="label" for="demo-input">Campo de texto</label><input class="input" id="demo-input" placeholder="Digite aqui"><p class="hint">Texto de ajuda.</p></div>
    <div class="field"><label class="label" for="demo-select">Seleção</label><select class="select" id="demo-select"><option>Opção um</option><option>Opção dois</option></select></div>
  </div>
  <h3 class="brand-sub">Tokens</h3>
  <dl class="token-list">
    <div><dt>Espaçamento</dt><dd>Base 4 px: 4 · 8 · 12 · 16 · 24 · 32 · 48 · 64 · 96</dd></div>
    <div><dt>Raios</dt><dd>6 px (detalhes) · 10 px (campos) · 16 px (cartões) · 24 px (destaques) · pílula (botões)</dd></div>
    <div><dt>Sombras</dt><dd>Três níveis: repouso, elevado e sobreposto</dd></div>
    <div><dt>Movimento</dt><dd>180 ms, curva suave; desligado com “reduzir movimento”</dd></div>
    <div><dt>Ícones</dt><dd>Traço de 2 px, cantos arredondados, grade 24 × 24</dd></div>
  </dl>
</section>
<?php
admin_footer();
