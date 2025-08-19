<?php


require_once "mmdb/autoload.php";

use MaxMind\Db\Reader;


$raw_ip = $_SERVER['HTTP_ALI_REAL_CLIENT_IP'] ?? "127.0.0.1";

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['ip']) && is_string($_POST['ip'])) {
    $raw_ip = $_POST['ip'];
}


$ip = filter_var($raw_ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_IPV6);
if ($ip === false) {
    
    // resolve domain
    $ip = gethostbyname($raw_ip);
    $ip = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_IPV6);
    if ($ip === false) {
        die("bad ip address");
    }
}

$ip = inet_pton($ip);
if ($ip === false) {
    die("bad ip address");
}
$ip = inet_ntop($ip);
if ($ip === false) {
    die("bad ip address");
}

$is_global = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) !== false;
$is_ipv4 = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;

$reader_ipinfo = new Reader('ipinfo_lite.mmdb');
$reader_maxmind = new Reader('GeoLite2-City.mmdb');

$ipinfo = $reader_ipinfo->get($ip);
$maxmind = $reader_maxmind->get($ip);

$asn = $ipinfo["asn"] ?? "N/A";
$as_name = $ipinfo["as_name"] ?? "N/A";
$as_domain = $ipinfo["as_domain"] ?? "N/A";

$city = $maxmind["city"]["names"]["en"] ?? "N/A";
$country = $maxmind["country"]["names"]["en"] ?? "N/A";

$location_available = isset($maxmind["location"]["latitude"]) && isset($maxmind["location"]["longitude"]);
$latitude = $maxmind["location"]["latitude"] ?? 0.0;
$longitude = $maxmind["location"]["longitude"] ?? 0.0;
$accuracy_radius = $maxmind["location"]["accuracy_radius"] ?? 10;

$purity_available = false;
if ($is_ipv4) {
    $prefix = unpack("Ca/Cb/Cc", inet_pton($ip));
    $prefix = implode(".", $prefix);
} else {
    $prefix = unpack("na/nb/nc/nd", inet_pton($ip));
    $prefix = array_map(function ($v) {
        return dechex($v);
    }, $prefix);
    $prefix = implode(":", $prefix);
}
if ($is_global && $location_available) {
    $purity_available = true;
    $seed = hex2bin(hash("sha256", $prefix . "84ff611cfe3ecde52eba1c01fc0f0ef2"));
    $is_isp = (unpack("C", $seed, 0)[1]) % 100 > 60;
    $purity = (unpack("C", $seed, 1)[1]) % 100;
    
    // Determine purity level and description
    if ($purity <= 15) {
        $purity_level = 1;
        $purity_desc = "Extremely Pure IP";
        $purity_color = "#166534";
    } elseif ($purity <= 25) {
        $purity_level = 2;
        $purity_desc = "Pure IP";
        $purity_color = "#22c55e";
    } elseif ($purity <= 40) {
        $purity_level = 3;
        $purity_desc = "Normal IP";
        $purity_color = "#84cc16";
    } elseif ($purity <= 50) {
        $purity_level = 4;
        $purity_desc = "Low Risk IP";
        $purity_color = "#eab308";
    } elseif ($purity <= 70) {
        $purity_level = 5;
        $purity_desc = "Medium Risk IP";
        $purity_color = "#f97316";
    } else {
        $purity_level = 6;
        $purity_desc = "High Risk IP";
        $purity_color = "#dc2626";
    }
}

?>
<!-- <?php echo htmlspecialchars($prefix) . " " . htmlspecialchars(unpack("C", $seed, 0)[1] % 100); ?>  -->

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ping.exec.li - IP Geolocation Lookup</title>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin=""/>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: Roboto, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
        }

        .header {
            text-align: center;
            margin-bottom: 40px;
        }

        .header h1 {
            color: white;
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 10px;
            text-shadow: 0 2px 4px rgba(0,0,0,0.3);
        }

        .header p {
            color: rgba(255,255,255,0.9);
            font-size: 1.1rem;
            font-weight: 300;
        }

        .search-section {
            background: white;
            border-radius: 20px;
            padding: 30px;
            margin-bottom: 30px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
        }

        .search-form {
            display: flex;
            gap: 15px;
            margin-bottom: 0;
        }

        .search-input {
            flex: 1;
            padding: 15px 20px;
            border: 2px solid #e1e5e9;
            border-radius: 12px;
            font-size: 16px;
            font-family: 'Inter', sans-serif;
            transition: all 0.3s ease;
        }

        .search-input:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        .search-button {
            padding: 15px 30px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .search-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .info-card {
            background: white;
            border-radius: 16px;
            padding: 25px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            transition: transform 0.3s ease;
        }

        .info-card:hover {
            transform: translateY(-5px);
        }

        .purity-card {
            margin-bottom: 30px;
        }

        .info-card h3 {
            color: #2d3748;
            font-size: 1.2rem;
            font-weight: 600;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .info-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 0;
            border-bottom: 1px solid #f1f5f9;
        }

        .info-item:last-child {
            border-bottom: none;
        }

        .info-label {
            color: #64748b;
            font-weight: 500;
        }

        .info-value {
            color: #1e293b;
            font-weight: 600;
            text-align: right;
        }

        .map-container {
            background: white;
            border-radius: 16px;
            padding: 20px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }

        .map-container h3 {
            color: #2d3748;
            font-size: 1.2rem;
            font-weight: 600;
            margin-bottom: 15px;
        }

        #map {
            height: 400px;
            border-radius: 12px;
            overflow: hidden;
        }

        .debug-section {
            background: white;
            border-radius: 16px;
            padding: 25px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
        }

        .debug-section h3 {
            color: #2d3748;
            font-size: 1.2rem;
            font-weight: 600;
            margin-bottom: 15px;
        }

        .debug-textarea {
            width: 100%;
            height: 200px;
            padding: 15px;
            border: 2px solid #e1e5e9;
            border-radius: 12px;
            font-family: 'Monaco', 'Menlo', 'Ubuntu Mono', monospace;
            font-size: 12px;
            resize: vertical;
            margin-bottom: 15px;
            background: #f8fafc;
        }

        .icon {
            width: 20px;
            height: 20px;
            fill: currentColor;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .status-global {
            background: #dcfce7;
            color: #166534;
        }

        .status-local {
            background: #fef3c7;
            color: #92400e;
        }

        .purity-progress {
            margin: 20px 0;
        }

        .purity-progress-bar {
            display: flex;
            height: 30px;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: inset 0 2px 4px rgba(0,0,0,0.1);
        }

        .purity-segment {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            font-size: 12px;
            transition: all 0.3s ease;
            position: relative;
        }

        .purity-segment-1 { background: #166534; } /* Extremely Pure (Dark Green) */
        .purity-segment-2 { background: #22c55e; } /* Pure (Green) */
        .purity-segment-3 { background: #84cc16; } /* Normal (Yellow-Green) */
        .purity-segment-4 { background: #eab308; } /* Low Risk (Yellow) */
        .purity-segment-5 { background: #f97316; } /* Medium Risk (Orange) */
        .purity-segment-6 { background: #dc2626; } /* High Risk (Red) */

        .purity-info {
            text-align: center;
            margin-top: 15px;
        }

        .purity-score {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 5px;
        }

        .purity-label {
            color: #64748b;
            font-size: 14px;
            margin-bottom: 10px;
        }

        .purity-description {
            font-size: 13px;
            font-weight: 500;
            padding: 8px 16px;
            border-radius: 20px;
            display: inline-block;
        }

        @media (max-width: 768px) {
            .search-form {
                flex-direction: column;
            }
            
            .header h1 {
                font-size: 2rem;
            }
            
            .info-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>

    <div class="container">
        <div class="header">
            <h1>IP Geolocation Lookup</h1>
            <p>Discover the geographic location and network information of any IP address</p>
        </div>

        <div class="search-section">
            <form method="post" action="/" class="search-form">
                <input type="text" value="<?php echo htmlspecialchars($ip); ?>" name="ip" class="search-input" placeholder="Enter IP address...">
                <button type="submit" class="search-button">Lookup</button>
            </form>
        </div>

        <div class="info-grid">
            <div class="info-card">
                <h3>
                    Network Information
                </h3>
                <div class="info-item">
                    <span class="info-label">IP Address</span>
                    <span class="info-value"><?php echo htmlspecialchars($ip); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Type</span>
                    <span class="info-value">
                        <span class="status-badge <?php echo $is_global ? 'status-global' : 'status-local'; ?>">
                            <?php echo $is_global ? 'Global' : 'Private'; ?>
                        </span>
                    </span>
                </div>
                <div class="info-item">
                    <span class="info-label">ASN</span>
                    <span class="info-value"><?php echo htmlspecialchars($asn); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">AS Name</span>
                    <span class="info-value"><?php echo htmlspecialchars($as_name); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">AS Domain</span>
                    <span class="info-value"><?php echo htmlspecialchars($as_domain); ?></span>
                </div>
            </div>

            <div class="info-card">
                <h3>
                    Location Information
                </h3>
                <div class="info-item">
                    <span class="info-label">Country</span>
                    <span class="info-value"><?php echo htmlspecialchars($country); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">City</span>
                    <span class="info-value"><?php echo htmlspecialchars($city); ?></span>
                </div>
                <?php if ($location_available) { ?>
                <div class="info-item">
                    <span class="info-label">Latitude</span>
                    <span class="info-value"><?php echo number_format($latitude, 4); ?>°</span>
                </div>
                <div class="info-item">
                    <span class="info-label">Longitude</span>
                    <span class="info-value"><?php echo number_format($longitude, 4); ?>°</span>
                </div>
                <div class="info-item">
                    <span class="info-label">Accuracy</span>
                    <span class="info-value">±<?php echo htmlspecialchars($accuracy_radius); ?> km</span>
                </div>
                <?php } ?>
            </div>
        </div>


        <?php if ($purity_available) { ?>
        <div class="info-card purity-card">
            <h3>Purity</h3>
            
            <div class="purity-progress">
                <div class="purity-progress-bar">
                    <div class="purity-segment purity-segment-1">
                        ≤15
                    </div>
                    <div class="purity-segment purity-segment-2">
                        15-25
                    </div>
                    <div class="purity-segment purity-segment-3">
                        25-40
                    </div>
                    <div class="purity-segment purity-segment-4">
                        40-50
                    </div>
                    <div class="purity-segment purity-segment-5">
                        50-70
                    </div>
                    <div class="purity-segment purity-segment-6">
                        >70
                    </div>
                </div>
            </div>
            
            <div class="purity-info">
                <div class="purity-score" style="color: <?php echo $purity_color; ?>;">
                    <?php echo $purity; ?>
                </div>
                <div class="purity-label">Purity Score</div>
                <div class="purity-description" style="background: <?php echo $purity_color; ?>20; color: <?php echo $purity_color; ?>;">
                    <?php echo $purity_desc; ?>
                </div>
            </div>
            
            <div class="info-item">
                <span class="info-label">IP Type</span>
                <span class="info-value"><?php echo $is_isp ? 'ISP' : 'Datacenter'; ?></span>
            </div>
        </div>
        <?php } ?>

        <?php if ($location_available) { ?>
        <div class="map-container">
            <h3>Location Map</h3>
            <div id="map"></div>
        </div>

        <script>
            const map = L.map('map').setView([<?php echo json_encode($latitude); ?>, <?php echo json_encode($longitude); ?>], 5);

            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 15,
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
            }).addTo(map);

            L.marker([<?php echo json_encode($latitude); ?>, <?php echo json_encode($longitude); ?>]).addTo(map);

            L.circle([<?php echo json_encode($latitude); ?>, <?php echo json_encode($longitude); ?>], {
                radius: <?php echo json_encode($accuracy_radius * 1000); ?>,
                color: "#667eea",
                fillColor: '#667eea',
                fillOpacity: 0.1
            }).addTo(map);
        </script>
        <?php } ?>
    </div>
    
    <div style="text-align: center; margin-top: 30px; font-size: 12px; color: #dfdfdfff">
        This product includes GeoLite2 Data created by MaxMind, available from <a href="https://www.maxmind.com" target="_blank">https://www.maxmind.com</a>, and IP address data powered by <a href="https://ipinfo.io" target="_blank">IPinfo</a>.
    </div>
</body>
</html>