<?php
if (!defined('ABSPATH')) exit;

class RepublicaReportesPage {
    private $posthog_url = "https://us.i.posthog.com/api/projects/105170/query/";
    private $posthog_key = "phx_zbJbtEWnxncZO0qaIMo51s3ZsyZWns6eE2M67tuwvwDINBI";

    public function __construct() {
        add_action('admin_menu', [$this, 'add_admin_menu']);
        add_action('admin_post_republica_export_xls_tab', [$this, 'handle_export_xls']);
    }

    public function add_admin_menu() {
        add_menu_page(
            'Reportes Avanzados',
            'Reportes',
            'manage_options',
            'republica_reportes_tabs',
            [$this, 'render_tabs_page'],
            'dashicons-chart-bar',
            3
        );
    }

    public function render_tabs_page() {
        $current_tab = isset($_GET['tab']) ? sanitize_key($_GET['tab']) : 'populares';
        $tabs = [
            'populares' => 'Más Populares',
            'mensual'   => 'Reporte Mensual',
            'anual'     => 'Comparativo Anual',
            'autores'   => 'Por Autor',
        ];
        ?>
        <div class="wrap">
            <h1>Reportes</h1>
            <h2 class="nav-tab-wrapper">
                <?php foreach ($tabs as $key => $label): ?>
                    <?php $class = ($current_tab === $key) ? ' nav-tab-active' : ''; ?>
                    <a href="<?php echo esc_url(add_query_arg(['tab' => $key])); ?>" class="nav-tab<?php echo esc_attr($class); ?>">
                        <?php echo esc_html($label); ?>
                    </a>
                <?php endforeach; ?>
            </h2>
            <div style="margin-top:20px;">
                <?php
                switch ($current_tab) {
                    case 'populares': $this->render_reporte_populares(); break;
                    case 'mensual':   $this->render_reporte_mensual(); break;
                    case 'anual':     $this->render_reporte_anual(); break;
                    case 'autores':   $this->render_reporte_autores(); break;
                }
                ?>
            </div>
        </div>
        <?php
    }

    private function render_reporte_populares() {
        $now_ts       = current_time('timestamp');
        $today        = wp_date('Y-m-d', $now_ts);
        $default_from = wp_date('Y-m-d', strtotime('-7 days', $now_ts));

        $category     = isset($_GET['category']) ? sanitize_text_field($_GET['category']) : '';
        $title        = isset($_GET['title']) ? sanitize_text_field($_GET['title']) : '';
        $per_page     = isset($_GET['per_page']) ? max(1, (int)$_GET['per_page']) : 100;
        $page         = max(1, (int)($_GET['paged'] ?? 1));
        $offset       = ($page - 1) * $per_page;

        $custom_start = isset($_GET['start_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['start_date']) ? $_GET['start_date'] : $default_from;
        $custom_end   = isset($_GET['end_date'])   && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['end_date'])   ? $_GET['end_date']   : $today;

        $export_xls   = isset($_GET['export_xls']) ? (int)$_GET['export_xls'] : 0;

        $cache_key = 'rep_pop_' . md5(serialize([
            $category, $title, $per_page, $page, $custom_start, $custom_end
        ]));

        $cache_data = get_transient($cache_key);
        if ($cache_data !== false) {
            $posts = $cache_data['posts'];
            $total = $cache_data['total'];
        } else {
            $api_params = [
                'limit'      => 500,
                'category'   => $category ?: null,
                'start_date' => $custom_start,
                'end_date'   => $custom_end,
                'cache-bust' => time()
            ];

            $api_url  = add_query_arg(array_filter($api_params, fn($v)=>$v!==null), site_url('/wp-json/republica/v1/popular-posts'));
            $response = wp_remote_get($api_url, ['timeout' => 20]);
            $body     = wp_remote_retrieve_body($response);
            $data     = json_decode($body, true);
            $posts    = is_array($data) && isset($data['data']) && is_array($data['data']) ? $data['data'] : [];

            if ($title) {
                $posts = array_values(array_filter($posts, fn($p) => stripos((string)$p['title'], $title) !== false));
            }

            usort($posts, fn($a,$b) => intval($b['views'] ?? 0) <=> intval($a['views'] ?? 0));
            $total = count($posts);
            set_transient($cache_key, ['posts' => $posts, 'total' => $total], 30 * MINUTE_IN_SECONDS);
        }

        $posts_paginated = array_slice($posts, $offset, $per_page);

        if ($export_xls) {
            $filename = "reporte_popularidad_" . date('Ymd_His') . ".xls";
            header("Content-Type: application/vnd.ms-excel; charset=UTF-8");
            header("Content-Disposition: attachment; filename=\"$filename\"");
            echo "\xEF\xBB\xBF";
            echo "Fecha\tTítulo\tCategoría Principal\tVistas\n";
            foreach($posts as $p) {
                $cat   = $p['yoast_primary_category']['name'] ?? ($p['categories'][0]['name'] ?? '');
                $date  = date_i18n('d/m/Y H:i', strtotime($p['date']));
                $views = intval($p['views'] ?? 0);
                $title_clean = str_replace(["\t","\n","\r"],[" "," "," "], (string)$p['title']);
                echo "$date\t{$title_clean}\t{$cat}\t{$views}\n";
            }
            exit;
        }

        $categories = get_categories(['hide_empty' => false, 'taxonomy'=>'category']);
        $xls_url = add_query_arg(
            [
                'action'      => 'republica_export_xls_tab',
                'tab'         => 'populares',
                'start_date'  => $custom_start,
                'end_date'    => $custom_end,
                'category'    => $category,
                'title'       => $title,
                'per_page'    => $per_page,
                'paged'       => $page,
            ],
            admin_url('admin-post.php')
        );

        ?>
        <h2>Reporte de Popularidad</h2>
        <form method="get" style="margin-bottom:20px;display:flex;gap:2em;flex-wrap:wrap;">
            <input type="hidden" name="page" value="republica_reportes_tabs" />
            <input type="hidden" name="tab" value="populares" />

            <div>
                <label>Desde:</label>
                <input type="date" name="start_date" value="<?php echo esc_attr($custom_start); ?>" />
            </div>
            <div>
                <label>Hasta:</label>
                <input type="date" name="end_date" value="<?php echo esc_attr($custom_end); ?>" />
            </div>

            <div>
                <label>Categoría:</label>
                <select name="category">
                    <option value="">Todas</option>
                    <?php foreach($categories as $cat): ?>
                        <option value="<?php echo esc_attr($cat->slug); ?>" <?php selected($category, $cat->slug); ?>>
                            <?php echo esc_html($cat->name); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Título:</label>
                <input type="text" name="title" value="<?php echo esc_attr($title); ?>" />
            </div>
            <div>
                <label>Mostrar:</label>
                <select name="per_page">
                    <option value="100" <?php selected($per_page, 100); ?>>Top 100</option>
                    <option value="500" <?php selected($per_page, 500); ?>>Top 500</option>
                </select>
            </div>
            <div style="display:flex;gap:.5rem;align-items:flex-end;">
                <button type="submit" class="button button-primary">Filtrar</button>
                <a href="<?php echo esc_url($xls_url); ?>" class="button">Descargar XLS</a>
            </div>
        </form>

        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Fecha</th>
                    <th>Título</th>
                    <th>Categoría Principal</th>
                    <th>Otras categorías</th>
                    <th>Vistas</th>
                </tr>
            </thead>
            <tbody>
            <?php
            $rank = 1 + $offset;
            foreach($posts_paginated as $p):
                $cat = $p['yoast_primary_category']['name'] ?? ($p['categories'][0]['name'] ?? '');
                $date = date_i18n('d/m/Y H:i', strtotime($p['date']));
                $views = intval($p['views'] ?? 0);
                $cat_names = array_map(fn($c) => $c['name'], $p['categories']);
                $cat_names = array_filter($cat_names, fn($cname) => $cname !== $cat);
                $other_cats = implode(', ', $cat_names);
                ?>
                <tr>
                    <td><?php echo esc_html($rank++); ?></td>
                    <td><?php echo esc_html($date); ?></td>
                    <td><a href="<?php echo esc_url(site_url('/noticia/'.$p['slug'])); ?>" target="_blank"><?php echo esc_html($p['title']); ?></a></td>
                    <td><?php echo esc_html($cat); ?></td>
                    <td><?php echo esc_html($other_cats); ?></td>
                    <td><?php echo esc_html($views); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php
        $total_pages = max(1, (int)ceil($total / $per_page));
        if ($total_pages > 1) {
            echo '<div class="tablenav"><div class="tablenav-pages">';
            echo paginate_links([
                'base'      => add_query_arg('paged', '%#%'),
                'format'    => '',
                'prev_text' => '«',
                'next_text' => '»',
                'total'     => $total_pages,
                'current'   => $page
            ]);
            echo '</div></div>';
        }
    }

    private function render_reporte_mensual() {
        echo "<h2>Reporte Mensual</h2>";
        $data = $this->fetch_posthog("
            SELECT formatDateTime(timestamp, '%Y-%m') AS mes,
                   COUNT(DISTINCT person_id) AS usuarios,
                   SUM(CASE WHEN properties.\$referrer LIKE '%facebook%' OR properties.\$referrer LIKE '%twitter%' OR properties.\$referrer LIKE '%instagram%' THEN 1 ELSE 0 END) AS redes,
                   SUM(CASE WHEN properties.\$referrer LIKE '%google%' THEN 1 ELSE 0 END) AS organico,
                   SUM(CASE WHEN properties.\$referrer = '' THEN 1 ELSE 0 END) AS directo,
                   COUNT(*) AS sesiones
            FROM events WHERE event = '\$pageview'
            GROUP BY mes ORDER BY mes DESC LIMIT 12
        ");
        $this->print_table($data, ['Mes','Usuarios','Redes','Orgánico','Directo','Sesiones'], 'mensual');
    }

    private function render_reporte_anual() {
        echo "<h2>Comparativo Anual</h2>";
        $data = $this->fetch_posthog("
            SELECT formatDateTime(timestamp, '%Y') AS anio,
                   formatDateTime(timestamp, '%m') AS mes,
                   COUNT(*) AS visitas,
                   SUM(CASE WHEN properties.\$referrer LIKE '%facebook%' OR properties.\$referrer LIKE '%twitter%' OR properties.\$referrer LIKE '%instagram%' THEN 1 ELSE 0 END) AS redes
            FROM events WHERE event = '\$pageview'
            GROUP BY anio, mes ORDER BY anio DESC, mes ASC
        ");
        $this->print_table($data, ['Año','Mes','Visitas','Redes'], 'anual');
    }

    private function render_reporte_autores() {
        echo "<h2>Reporte por Autor</h2>";
        $now_ts       = current_time('timestamp');
        $today        = wp_date('Y-m-d', $now_ts);
        $default_from = wp_date('Y-m-d', strtotime('-7 days', $now_ts));

        $start = isset($_GET['start_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['start_date']) ? $_GET['start_date'] : $default_from;
        $end   = isset($_GET['end_date'])   && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['end_date'])   ? $_GET['end_date']   : $today;
        $per_page = isset($_GET['per_page']) ? max(1, (int)$_GET['per_page']) : 100;

        $days = max(1, (int)ceil((strtotime($end.' 23:59:59') - strtotime($start.' 00:00:00')) / DAY_IN_SECONDS));

        // 1) Trae posts publicados en el rango
        $posts = get_posts([
            'post_type'      => 'post',
            'date_query'     => [[
                'after'     => $start . ' 00:00:00',
                'before'    => $end   . ' 23:59:59',
                'inclusive' => true
            ]],
            'posts_per_page' => -1,
            'post_status'    => 'publish',
            'fields'         => 'ids'
        ]);

        // Mapea autores y lista de slugs
        $autores = [];      // nombre => ['articulos'=>n, 'views'=>m]
        $post_authors = []; // post_id => [author_name, ...]
        $slugs = [];
        if (function_exists('get_coauthors')) {
            foreach ($posts as $post_id) {
                $coauthors = get_coauthors($post_id);
                $names = [];
                foreach ($coauthors as $a) {
                    $name = $a->display_name;
                    if (!$name) continue;
                    $names[] = $name;
                    if (!isset($autores[$name])) $autores[$name] = ['articulos'=>0, 'views'=>0];
                    $autores[$name]['articulos']++;
                }
                if ($names) {
                    $post_authors[$post_id] = $names;
                    $slugs[] = get_post_field('post_name', $post_id);
                }
            }
        }

        // 2) Vistas por slug (consulta directa a PostHog, solo para slugs del rango)
        $views_by_slug = $this->fetch_views_for_slugs($start, $end, $slugs);

        // 3) Suma vistas por autor
        foreach ($posts as $pid) {
            $slug = get_post_field('post_name', $pid);
            $views = (int)($views_by_slug[$slug] ?? 0);
            if (!$views) continue;
            if (!isset($post_authors[$pid])) continue;
            foreach ($post_authors[$pid] as $name) {
                if (!isset($autores[$name])) $autores[$name] = ['articulos'=>0,'views'=>0];
                $autores[$name]['views'] += $views;
            }
        }

        // 4) Arma filas
        $rows = [];
        foreach ($autores as $autor => $d) {
            $rows[] = [
                'autor'      => $autor,
                'articulos'  => (int)$d['articulos'],
                'views'      => (int)$d['views'],
                'prom_dia'   => round($d['articulos'] / $days, 2)
            ];
        }
        usort($rows, fn($a,$b)=> $b['views'] <=> $a['views']);
        $rows = array_slice($rows, 0, $per_page);

        // UI
        $xls_url = add_query_arg(
            [
                'action'     => 'republica_export_xls_tab',
                'tab'        => 'autores',
                'start_date' => $start,
                'end_date'   => $end,
                'per_page'   => $per_page,
            ],
            admin_url('admin-post.php')
        );
        ?>
        <form method="get" style="margin-bottom:20px;display:flex;gap:2em;flex-wrap:wrap;">
            <input type="hidden" name="page" value="republica_reportes_tabs" />
            <input type="hidden" name="tab" value="autores" />

            <div>
                <label>Desde:</label>
                <input type="date" name="start_date" value="<?php echo esc_attr($start); ?>" />
            </div>
            <div>
                <label>Hasta:</label>
                <input type="date" name="end_date" value="<?php echo esc_attr($end); ?>" />
            </div>
            <div>
                <label>Mostrar:</label>
                <select name="per_page">
                    <option value="100" <?php selected($per_page, 100); ?>>Top 100</option>
                    <option value="500" <?php selected($per_page, 500); ?>>Top 500</option>
                </select>
            </div>
            <div style="display:flex;gap:.5rem;align-items:flex-end;">
                <button type="submit" class="button button-primary">Filtrar</button>
                <a href="<?php echo esc_url($xls_url); ?>" class="button">Descargar XLS</a>
            </div>
        </form>

        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Autor</th>
                    <th>Artículos</th>
                    <th>Vistas Totales</th>
                    <th>Promedio/día</th>
                </tr>
            </thead>
            <tbody>
            <?php
            $rank = 1;
            foreach ($rows as $r):
            ?>
                <tr>
                    <td><?php echo esc_html($rank++); ?></td>
                    <td><?php echo esc_html($r['autor']); ?></td>
                    <td><?php echo esc_html($r['articulos']); ?></td>
                    <td><?php echo esc_html($r['views']); ?></td>
                    <td><?php echo esc_html($r['prom_dia']); ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php
    }

    /* -------- Helpers PostHog -------- */

    private function fetch_views_for_slugs($startDate, $endDate, $slugs) {
        $slugs = array_values(array_unique(array_filter(array_map([$this,'sanitize_slug'], (array)$slugs))));
        if (empty($slugs)) return [];

        // caché por rango+slugs (hash truncado para no crecer demasiado)
        $cache_key = 'rep_aut_views_' . md5($startDate.'|'.$endDate.'|'.substr(implode(',', $slugs), 0, 500));
        $cached = get_transient($cache_key);
        if ($cached !== false) return $cached;

        $out = [];
        $chunks = array_chunk($slugs, 400); // evitar queries enormes
        foreach ($chunks as $chunk) {
            $in_list = implode(',', array_map(fn($s)=>"'".$s."'", $chunk));
            $start = $startDate . " 00:00:00";
            $end   = $endDate   . " 23:59:59";
            $hogql = "
                SELECT replace(properties.\$pathname, '/noticia/', '') AS slug,
                       COUNT(*) AS views
                FROM events
                WHERE event = '\$pageview'
                  AND properties.\$pathname LIKE '/noticia/%'
                  AND timestamp >= parseDateTimeBestEffort('$start')
                  AND timestamp <= parseDateTimeBestEffort('$end')
                  AND replace(properties.\$pathname, '/noticia/', '') IN ($in_list)
                GROUP BY slug
            ";
            $rows = $this->fetch_posthog($hogql);
            foreach ($rows as $r) {
                // $r puede venir como array indexado o asociativo según PostHog
                $slug  = is_array($r) ? ($r['slug'] ?? ($r[0] ?? '')) : '';
                $views = (int)(is_array($r) ? ($r['views'] ?? ($r[1] ?? 0)) : 0);
                if ($slug) $out[$slug] = ($out[$slug] ?? 0) + $views;
            }
        }

        set_transient($cache_key, $out, 30 * MINUTE_IN_SECONDS);
        return $out;
    }

    private function sanitize_slug($s) {
        $s = (string)$s;
        $s = strtolower($s);
        // permite a-z, 0-9 y guiones (slugs típicos de WP)
        return preg_replace('/[^a-z0-9\-]/', '', $s);
    }

    private function fetch_posthog($hogql) {
        if (!$this->posthog_key || !$this->posthog_url) return [];
        $body = ['query'=>['kind'=>'HogQLQuery','query'=>$hogql]];
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $this->posthog_url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Authorization: Bearer {$this->posthog_key}",
            "Content-Type: application/json",
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, wp_json_encode($body));
        curl_setopt($ch, CURLOPT_TIMEOUT, 25);
        $response = curl_exec($ch);
        if (curl_errno($ch)) { curl_close($ch); return []; }
        curl_close($ch);
        $data = json_decode($response,true);
        return isset($data['results']) && is_array($data['results']) ? $data['results'] : [];
    }

    private function print_table($data, $headers, $tab) {
        if (!$data) { echo "<p>No hay datos.</p>"; return; }
        echo '<table class="wp-list-table widefat fixed striped"><thead><tr>';
        foreach ($headers as $h) echo '<th>'.esc_html($h).'</th>';
        echo '</tr></thead><tbody>';
        foreach ($data as $row) {
            echo "<tr>";
            foreach ($row as $cell) echo '<td>'.esc_html((string)$cell).'</td>';
            echo "</tr>";
        }
        echo '</tbody></table>';

        $xls_url = add_query_arg(array_merge($_GET, ['action'=>'republica_export_xls_tab','tab'=>$tab]), admin_url('admin-post.php'));
        echo "<p><a href='".esc_url($xls_url)."' class='button'>Exportar a XLS</a></p>";
    }

    public function handle_export_xls() {
        if (!current_user_can('manage_options')) wp_die('No autorizado');
        $tab = isset($_GET['tab']) ? sanitize_key($_GET['tab']) : '';
        $filename = "reporte_{$tab}_" . date('Ymd_His') . ".xls";

        nocache_headers();
        header("Content-Type: application/vnd.ms-excel; charset=UTF-8");
        header("Content-Disposition: attachment; filename=\"{$filename}\"");
        echo "\xEF\xBB\xBF";

        switch ($tab) {
            case 'mensual':
                $data = $this->fetch_posthog("SELECT formatDateTime(timestamp, '%Y-%m') AS mes, COUNT(DISTINCT person_id) AS usuarios, COUNT(*) AS sesiones FROM events WHERE event = '\$pageview' GROUP BY mes ORDER BY mes DESC LIMIT 12");
                $headers = ['Mes','Usuarios','Sesiones'];
                echo implode("\t", $headers)."\n";
                foreach ($data as $row) {
                    $out = array_map(fn($v)=>(string)$v, $row);
                    echo implode("\t", $out)."\n";
                }
                exit;

            case 'anual':
                $data = $this->fetch_posthog("SELECT formatDateTime(timestamp, '%Y') AS anio, formatDateTime(timestamp, '%m') AS mes, COUNT(*) AS visitas FROM events WHERE event = '\$pageview' GROUP BY anio, mes ORDER BY anio DESC, mes ASC");
                $headers = ['Año','Mes','Visitas'];
                echo implode("\t", $headers)."\n";
                foreach ($data as $row) {
                    $out = array_map(fn($v)=>(string)$v, $row);
                    echo implode("\t", $out)."\n";
                }
                exit;

            case 'autores':
                $now_ts = current_time('timestamp');
                $today  = wp_date('Y-m-d', $now_ts);
                $start  = isset($_GET['start_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['start_date']) ? $_GET['start_date'] : wp_date('Y-m-d', strtotime('-7 days', $now_ts));
                $end    = isset($_GET['end_date'])   && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['end_date'])   ? $_GET['end_date']   : $today;

                $days = max(1, (int)ceil((strtotime($end.' 23:59:59') - strtotime($start.' 00:00:00')) / DAY_IN_SECONDS));

                $posts = get_posts([
                    'post_type'      => 'post',
                    'date_query'     => [[
                        'after'     => $start . ' 00:00:00',
                        'before'    => $end   . ' 23:59:59',
                        'inclusive' => true
                    ]],
                    'posts_per_page' => -1,
                    'post_status'    => 'publish',
                    'fields'         => 'ids'
                ]);

                $autores = [];
                $post_authors = [];
                $slugs = [];
                if (function_exists('get_coauthors')) {
                    foreach ($posts as $post_id) {
                        $coauthors = get_coauthors($post_id);
                        $names = [];
                        foreach ($coauthors as $a) {
                            $name = $a->display_name;
                            if (!$name) continue;
                            $names[] = $name;
                            if (!isset($autores[$name])) $autores[$name] = ['articulos'=>0, 'views'=>0];
                            $autores[$name]['articulos']++;
                        }
                        if ($names) {
                            $post_authors[$post_id] = $names;
                            $slugs[] = get_post_field('post_name', $post_id);
                        }
                    }
                }

                $views_by_slug = $this->fetch_views_for_slugs($start, $end, $slugs);

                foreach ($posts as $pid) {
                    $slug = get_post_field('post_name', $pid);
                    $views = (int)($views_by_slug[$slug] ?? 0);
                    if (!$views) continue;
                    if (!isset($post_authors[$pid])) continue;
                    foreach ($post_authors[$pid] as $name) {
                        if (!isset($autores[$name])) $autores[$name] = ['articulos'=>0,'views'=>0];
                        $autores[$name]['views'] += $views;
                    }
                }

                $headers = ['Autor','Artículos','Vistas Totales','Promedio/día'];
                echo implode("\t", $headers)."\n";
                foreach ($autores as $autor=>$d) {
                    $row = [
                        $autor,
                        (int)$d['articulos'],
                        (int)$d['views'],
                        round($d['articulos'] / $days, 2)
                    ];
                    $out = array_map(fn($v)=>(string)$v, $row);
                    echo implode("\t", $out)."\n";
                }
                exit;

            case 'populares':
                $now_ts       = current_time('timestamp');
                $today        = wp_date('Y-m-d', $now_ts);
                $default_from = wp_date('Y-m-d', strtotime('-7 days', $now_ts));

                $start = isset($_GET['start_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['start_date']) ? $_GET['start_date'] : $default_from;
                $end   = isset($_GET['end_date'])   && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['end_date'])   ? $_GET['end_date']   : $today;
                $category = isset($_GET['category']) ? sanitize_text_field($_GET['category']) : '';
                $title    = isset($_GET['title']) ? sanitize_text_field($_GET['title']) : '';

                $api_params = [
                    'limit'      => 500,
                    'category'   => $category ?: null,
                    'start_date' => $start,
                    'end_date'   => $end,
                    'cache-bust' => time()
                ];
                $api_url  = add_query_arg(array_filter($api_params, fn($v)=>$v!==null), site_url('/wp-json/republica/v1/popular-posts'));
                $response = wp_remote_get($api_url, ['timeout' => 20]);
                $body     = wp_remote_retrieve_body($response);
                $data     = json_decode($body, true);
                $posts    = is_array($data) && isset($data['data']) && is_array($data['data']) ? $data['data'] : [];

                if ($title) {
                    $posts = array_values(array_filter($posts, fn($p) => stripos((string)$p['title'], $title) !== false));
                }
                usort($posts, fn($a,$b) => intval($b['views'] ?? 0) <=> intval($a['views'] ?? 0));

                echo "Fecha\tTítulo\tCategoría Principal\tVistas\n";
                foreach ($posts as $p) {
                    $cat   = $p['yoast_primary_category']['name'] ?? ($p['categories'][0]['name'] ?? '');
                    $date  = date_i18n('d/m/Y H:i', strtotime($p['date']));
                    $views = intval($p['views'] ?? 0);
                    $title_clean = str_replace(["\t","\n","\r"],[" "," "," "], (string)$p['title']);
                    echo "{$date}\t{$title_clean}\t{$cat}\t{$views}\n";
                }
                exit;

            default:
                echo "No implementado";
                exit;
        }
    }
}

new RepublicaReportesPage();
