<?php 

function fetch_bccr_exchange_rate($request) {
    // Obtener la fecha desde los parámetros y establecer la clave de caché
    $date = $request->get_param('date');
    $cache_key = 'bccr_exchanges_rates_' . $date;
    $fallback_cache_key = 'bccr_last_valid_response';

    // Verificar si ya tenemos datos en caché para esta fecha
    $cached_data = get_transient($cache_key);
    if ($cached_data !== false) {
        return rest_ensure_response($cached_data);
    }

    // Indicadores para "COMPRA" y "VENTA"
    $indicator_compra = '317';
    $indicator_venta = '318';

    // Función para hacer la solicitud y extraer `NUM_VALOR`
    function get_exchange_value($indicator, $date) {
        $response = wp_remote_post('https://gee.bccr.fi.cr/Indicadores/Suscripciones/WS/wsindicadoreseconomicos.asmx/ObtenerIndicadoresEconomicos', [
            'body' => [
                'Indicador'         => $indicator,
                'FechaInicio'       => $date,
                'FechaFinal'        => $date,
                'SubNiveles'        => 'S',
                'Nombre'            => 'La Republica',
                'CorreoElectronico' => 'webmaster@larepublica.net',
                'Token'             => 'BE26A0TU1L',
            ],
            'timeout' => 15, // Aumentar timeout para evitar fallos por lentitud
        ]);

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return null;
        }

        $body = wp_remote_retrieve_body($response);
        if (empty($body)) {
            return null;
        }

        $xml = @simplexml_load_string($body);
        if ($xml === false || empty($xml->xpath('//NUM_VALOR'))) {
            return null;
        }
        
        return (float) str_replace(',', '.', $xml->xpath('//NUM_VALOR')[0]);
    }

    // Obtener valores de compra y venta
    $compra = get_exchange_value($indicator_compra, $date);
    $venta = get_exchange_value($indicator_venta, $date);

    // Verificar si hubo error al obtener las tasas principales
    $api_error = ($compra === null || $venta === null);

    // Función para extraer y procesar la tabla de resultados en JSON
    function get_exchange_rate_table_json() {
        $response = wp_remote_get('https://gee.bccr.fi.cr/IndicadoresEconomicos/Cuadros/frmConsultaTCVentanilla.aspx', [
            'timeout' => 15, // Aumentar timeout
        ]);

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return [];
        }

        $html = mb_convert_encoding(wp_remote_retrieve_body($response), 'HTML-ENTITIES', 'UTF-8');
        $dom = new DOMDocument();
        @$dom->loadHTML($html);

        $table_data = [];
        $last_tipo_entidad = '';
        $tables = $dom->getElementsByTagName('table');

        foreach ($tables as $table) {
            if ($table->getAttribute('title') === 'Resultado de la consulta') {
                foreach ($table->getElementsByTagName('tr') as $row) {
                    $cells = $row->getElementsByTagName('td');
                    if ($cells->length >= 5) {
                        
                        $entidad_autorizada = trim($cells->item(1)->textContent);
                        $tipo_entidad = trim($cells->item(0)->textContent);

                        // Validar que entidad_autorizada no sea "Entidad Autorizada" o esté vacío
                        if ($entidad_autorizada == 'Entidad Autorizada' || strlen($entidad_autorizada) <= 2) {
                            continue; // Omitir esta fila
                        }

                        // Si tipo_entidad tiene 2 o menos caracteres, usa el último valor válido
                        if (strlen($tipo_entidad) <= 2) {
                            $tipo_entidad = $last_tipo_entidad;
                        } else {
                            $last_tipo_entidad = $tipo_entidad;
                        }

                        // Reemplazar coma decimal por punto para asegurar precisión
                        $compra = (float) str_replace(',', '.', trim($cells->item(2)->textContent));
                        $venta = (float) str_replace(',', '.', trim($cells->item(3)->textContent));
                        $diferencia = (float) str_replace(',', '.', trim($cells->item(4)->textContent));

                        $table_data[] = [
                            'tipo_entidad' => $tipo_entidad,
                            'entidad_autorizada' => trim($cells->item(1)->textContent),
                            'compra' => round($compra, 1),
                            'venta' => round($venta, 1),
                            'diferencia' => $diferencia,
                        ];
                    }
                }
                break;
            }
        }

        return $table_data;
    }

    // Obtener la tabla de resultados en formato JSON
    $exchange_rate_table_json = get_exchange_rate_table_json();
    $table_error = empty($exchange_rate_table_json);

    // Si ambas solicitudes fallaron, intentar obtener la última respuesta válida
    if ($api_error && $table_error) {
        $last_valid_response = get_transient($fallback_cache_key);
        if ($last_valid_response !== false) {
            return rest_ensure_response($last_valid_response);
        }
        // Si no hay respuesta válida anterior, devolver un error
        return new WP_Error('api_error', 'No se pudo obtener datos del BCCR y no hay datos en caché', ['status' => 503]);
    }

    // Si falla la API principal pero tenemos datos de tabla, usar promedios
    if ($api_error && !$table_error) {
        // Calcular promedios de compra y venta de la tabla
        $sum_compra = $sum_venta = 0;
        $count = count($exchange_rate_table_json);
        
        foreach ($exchange_rate_table_json as $item) {
            $sum_compra += $item['compra'];
            $sum_venta += $item['venta'];
        }
        
        $compra = $count > 0 ? $sum_compra / $count : 0;
        $venta = $count > 0 ? $sum_venta / $count : 0;
    }

    // Ordenar y obtener los mejores valores de compra y venta
    if (!empty($exchange_rate_table_json)) {
        $mejores_tasas_compra = $exchange_rate_table_json;
        usort($mejores_tasas_compra, function ($a, $b) {
            return $b['compra'] <=> $a['compra'];
        });
        $mejores_tasas_compra = array_slice($mejores_tasas_compra, 0, 5);

        $mejores_tasas_venta = $exchange_rate_table_json;
        usort($mejores_tasas_venta, function ($a, $b) {
            return $a['venta'] <=> $b['venta'];
        });
        $mejores_tasas_venta = array_slice($mejores_tasas_venta, 0, 5);
    } else {
        $mejores_tasas_compra = $mejores_tasas_venta = [];
    }

    // Preparar la respuesta final
    $response_data = [
        'compra' => round($compra, 1),
        'venta'  => round($venta, 1),
        'tabla' => $exchange_rate_table_json,
        'mejores_tasas' => [
            'compra' => $mejores_tasas_compra,
            'venta' => $mejores_tasas_venta
        ],
        'fecha' => $date,
        'fuente' => 'BCCR',
        'estado' => $api_error ? 'parcial' : 'completo'
    ];

    // Almacenar en caché la respuesta final por 12 horas
    set_transient($cache_key, $response_data, 12 * HOUR_IN_SECONDS);
    
    // Guardar también como última respuesta válida (sin vencimiento)
    set_transient($fallback_cache_key, $response_data, 30 * DAY_IN_SECONDS);

    return rest_ensure_response($response_data);
}
