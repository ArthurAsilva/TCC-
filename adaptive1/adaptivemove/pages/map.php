<?php
$page_title = 'Academias Próximas';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';

// Academias padrão (usadas caso o BD esteja vazio)
$gyms_default = [
    ['id'=>1,'name'=>'Smartfit Paulista',           'address'=>'Avenida Paulista, 1000 - Bela Vista, São Paulo - SP',          'phone'=>'(11) 3256-8900','latitude'=>'-23.5505','longitude'=>'-46.6333','opening_hours'=>'06:00 - 23:00','rating'=>4.5,'features'=>['Musculação','Cardio','Yoga','Piscina','Sauna'],          'distance'=>'0.5 km'],
    ['id'=>2,'name'=>'Bio Ritmo - Ibirapuera',      'address'=>'Avenida Ibirapuera, 500 - Vila Mariana, São Paulo - SP',        'phone'=>'(11) 5084-1000','latitude'=>'-23.5732','longitude'=>'-46.6583','opening_hours'=>'07:00 - 22:00','rating'=>4.7,'features'=>['Musculação','CrossFit','Pilates','Nutrição','Personal'],'distance'=>'1.8 km'],
    ['id'=>3,'name'=>'Bodytech Iguatemi',            'address'=>'Av. Brigadeiro Faria Lima, 1191 - Pinheiros, São Paulo - SP',  'phone'=>'(11) 3064-1000','latitude'=>'-23.5612','longitude'=>'-46.6712','opening_hours'=>'06:00 - 23:00','rating'=>4.6,'features'=>['Musculação','Yoga','Meditação','Spa','Piscina'],          'distance'=>'1.2 km'],
    ['id'=>4,'name'=>'Ultra Academia Paulista',      'address'=>'Avenida Paulista, 2064 - Bela Vista, São Paulo - SP',          'phone'=>'(11) 3287-1000','latitude'=>'-23.5545','longitude'=>'-46.6545','opening_hours'=>'06:00 - 22:00','rating'=>4.8,'features'=>['HIIT','Cardio','Musculação','Sauna','Nutrição'],          'distance'=>'0.8 km'],
];

// Buscar do banco de dados
$gyms = [];
$result = $conn->query("SELECT * FROM gyms LIMIT 20");
if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        // normalizar features para array
        if (is_string($row['features'] ?? null)) {
            $row['features'] = array_map('trim', explode(',', $row['features']));
        }
        if (empty($row['features'])) {
            $row['features'] = ['Musculação', 'Cardio'];
        }
        $row['distance'] = '—';
        $gyms[] = $row;
    }
}
if (empty($gyms)) $gyms = $gyms_default;

// Chave do Google Maps lida de variável de ambiente
$maps_api_key = $_ENV['GOOGLE_MAPS_KEY'] ?? '';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> - AdaptiveMove</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .map-container { min-height: calc(100vh - 80px); padding: 3rem 0; animation: fadeIn .6s ease-in; }
        .map-header { margin-bottom: 2rem; }
        .map-content { display: grid; grid-template-columns: 1fr 350px; gap: 2rem; }
        #map { width:100%; height:600px; border-radius:1rem; border:2px solid rgba(0,212,255,.2); overflow:hidden; animation:slideUp .6s ease-out; background: #0f1419; display:flex; align-items:center; justify-content:center; }
        #map-placeholder { text-align:center; color: var(--gray); }
        #map-placeholder i { font-size:3rem; color:var(--accent-bright); margin-bottom:1rem; display:block; }
        .gyms-list { background:rgba(0,212,255,.05); border:2px solid rgba(0,212,255,.2); border-radius:1rem; padding:1.5rem; height:600px; overflow-y:auto; animation:slideUp .6s ease-out .1s backwards; }
        .gyms-list h3 { color:var(--accent-bright); margin-bottom:1.5rem; display:flex; align-items:center; gap:.5rem; }
        .gym-item { background:rgba(0,212,255,.05); border:2px solid rgba(0,212,255,.1); border-radius:.75rem; padding:1rem; margin-bottom:1rem; cursor:pointer; transition:var(--transition); }
        .gym-item:hover, .gym-item.active { border-color:var(--accent-bright); background:rgba(0,212,255,.1); transform:translateX(5px); }
        .gym-name { color:var(--accent-bright); font-weight:600; margin-bottom:.5rem; }
        .gym-info { color:var(--gray); font-size:.85rem; display:flex; align-items:center; gap:.5rem; margin-bottom:.3rem; }
        .gym-rating { color:#ffd700; font-size:.9rem; margin-top:.5rem; }
        .gym-features { display:flex; flex-wrap:wrap; gap:.3rem; margin-top:.5rem; }
        .feature-tag { display:inline-block; background:rgba(0,212,255,.2); color:var(--accent-bright); padding:.2rem .5rem; border-radius:.3rem; font-size:.7rem; font-weight:600; }
        .filter-section { background:rgba(0,212,255,.05); border:2px solid rgba(0,212,255,.2); border-radius:1rem; padding:1.5rem; margin-bottom:2rem; }
        .filter-section h3 { color:var(--accent-bright); margin-bottom:1rem; }
        .filter-group { margin-bottom:1rem; }
        .filter-group label { display:flex; align-items:center; gap:.5rem; color:var(--ice); cursor:pointer; margin-bottom:.5rem; }
        .filter-group input[type=checkbox] { cursor:pointer; width:18px; height:18px; accent-color:var(--accent-bright); }
        .filter-group input[type=range] { width:100%; cursor:pointer; accent-color:var(--accent-bright); }
        .distance-value { color:var(--accent-bright); font-weight:600; margin-top:.5rem; }
        .maps-key-notice { background:rgba(255,193,7,.1); border:2px solid rgba(255,193,7,.4); border-radius:.75rem; padding:1rem; margin-bottom:1.5rem; color:#FFC107; font-size:.9rem; display:flex; align-items:center; gap:.75rem; }
        @media(max-width:1024px){ .map-content{grid-template-columns:1fr;} #map{height:400px;} .gyms-list{height:auto;max-height:400px;} }
        @media(max-width:768px){ #map{height:300px;} .gyms-list{max-height:300px;} }
    </style>
</head>
<body>
    <?php include '../includes/header.php'; ?>

    <div class="map-container">
        <div class="container">
            <div class="map-header">
                <div class="section-header">
                    <div class="section-badge"><span class="badge-dot"></span><span>Localize Academias</span></div>
                    <h2>Academias AdaptiveMove Próximas</h2>
                    <p>Encontre a unidade mais próxima de você</p>
                </div>
            </div>

            <?php if (empty($maps_api_key)): ?>
            <div class="maps-key-notice">
                <i class="fas fa-info-circle"></i>
                <span>Para ativar o mapa interativo, adicione a variável <strong>GOOGLE_MAPS_KEY</strong> no seu arquivo <code>.env</code>.
                Obtenha uma chave em <a href="https://console.cloud.google.com" target="_blank" style="color:#FFC107;">console.cloud.google.com</a>.</span>
            </div>
            <?php endif; ?>

            <div class="filter-section">
                <h3><i class="fas fa-filter"></i> Filtros</h3>
                <div class="filter-group">
                    <label><input type="checkbox" id="filterOpen" checked> Apenas abertas agora</label>
                </div>
                <div class="filter-group">
                    <label><input type="checkbox" id="filterRating" checked> Avaliação acima de 4.5</label>
                </div>
                <div class="filter-group">
                    <label>Distância máxima:</label>
                    <input type="range" id="distanceFilter" min="1" max="50" value="50">
                    <div class="distance-value"><span id="distanceValue">50</span> km</div>
                </div>
            </div>

            <div class="map-content">
                <div id="map">
                    <?php if (empty($maps_api_key)): ?>
                    <div id="map-placeholder">
                        <i class="fas fa-map-marked-alt"></i>
                        <p>Configure a chave do Google Maps para ver o mapa interativo.</p>
                        <p style="font-size:.8rem; margin-top:.5rem;">As academias estão listadas ao lado →</p>
                    </div>
                    <?php endif; ?>
                </div>
                <div class="gyms-list">
                    <h3><i class="fas fa-list"></i> Academias</h3>
                    <div id="gymsList"></div>
                </div>
            </div>
        </div>
    </div>

    <?php if (!empty($maps_api_key)): ?>
    <script src="https://maps.googleapis.com/maps/api/js?key=<?php echo htmlspecialchars($maps_api_key); ?>&callback=initMap" async defer></script>
    <?php endif; ?>

    <script>
        const gyms = <?php echo json_encode($gyms, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        let map, markers = [], infoWindows = [];
        const initialLocation = { lat: -23.5505, lng: -46.6333 };
        const mapsEnabled = <?php echo empty($maps_api_key) ? 'false' : 'true'; ?>;

        function initMap() {
            map = new google.maps.Map(document.getElementById('map'), {
                zoom: 13,
                center: initialLocation,
                styles: [
                    { elementType:'geometry',           stylers:[{color:'#0f1419'}] },
                    { elementType:'labels.text.stroke', stylers:[{color:'#0f1419'}] },
                    { elementType:'labels.text.fill',   stylers:[{color:'#e8f7ff'}] },
                    { featureType:'road', elementType:'geometry',        stylers:[{color:'#1a1f2e'}] },
                    { featureType:'road', elementType:'labels.text.fill',stylers:[{color:'#a0aec0'}] },
                    { featureType:'water',elementType:'geometry',        stylers:[{color:'#001a4d'}] }
                ]
            });
            addMarkers();
        }

        function addMarkers() {
            gyms.forEach((gym, i) => {
                if (!mapsEnabled || !map) return;
                const marker = new google.maps.Marker({
                    position: { lat: parseFloat(gym.latitude), lng: parseFloat(gym.longitude) },
                    map,
                    title: gym.name,
                    icon: 'https://maps.google.com/mapfiles/ms/icons/blue-dot.png'
                });
                const feats = Array.isArray(gym.features) ? gym.features.join(', ') : (gym.features || '');
                const iw = new google.maps.InfoWindow({
                    content: `<div style="color:#0f1419;padding:10px;font-family:Arial;max-width:250px;">
                        <h3 style="margin:0 0 8px;color:#00D4FF;font-size:14px;">${gym.name}</h3>
                        <p style="margin:5px 0;font-size:12px;"><strong>📍</strong> ${gym.address}</p>
                        <p style="margin:5px 0;font-size:12px;"><strong>📞</strong> ${gym.phone}</p>
                        <p style="margin:5px 0;font-size:12px;"><strong>🕐</strong> ${gym.opening_hours}</p>
                        <p style="margin:5px 0;font-size:12px;"><strong>⭐</strong> ${gym.rating}/5</p>
                        <p style="margin:8px 0 0;font-size:11px;color:#555;">${feats}</p>
                    </div>`
                });
                marker.addListener('click', () => {
                    infoWindows.forEach(x => x.close());
                    iw.open(map, marker);
                    document.querySelectorAll('.gym-item').forEach(el => el.classList.remove('active'));
                    document.getElementById('gym-' + i)?.classList.add('active');
                });
                markers.push(marker);
                infoWindows.push(iw);
            });
        }

        function populateGymsList() {
            const list = document.getElementById('gymsList');
            list.innerHTML = '';
            gyms.forEach((gym, i) => {
                const feats = Array.isArray(gym.features) ? gym.features : [];
                const el = document.createElement('div');
                el.className = 'gym-item';
                el.id = 'gym-' + i;
                el.innerHTML = `
                    <div class="gym-name">${gym.name}</div>
                    <div class="gym-info"><i class="fas fa-map-marker-alt"></i><span>${gym.address.substring(0,45)}…</span></div>
                    <div class="gym-info"><i class="fas fa-phone"></i><span>${gym.phone || '—'}</span></div>
                    <div class="gym-info"><i class="fas fa-clock"></i><span>${gym.opening_hours || '—'}</span></div>
                    <div class="gym-rating"><i class="fas fa-star"></i> ${gym.rating}/5</div>
                    <div class="gym-features">${feats.slice(0,3).map(f=>`<span class="feature-tag">${f}</span>`).join('')}</div>
                `;
                el.addEventListener('click', () => {
                    if (mapsEnabled && map) {
                        map.panTo({ lat: parseFloat(gym.latitude), lng: parseFloat(gym.longitude) });
                        map.setZoom(15);
                        if (markers[i]) google.maps.event.trigger(markers[i], 'click');
                    }
                    document.querySelectorAll('.gym-item').forEach(x => x.classList.remove('active'));
                    el.classList.add('active');
                });
                list.appendChild(el);
            });
        }

        document.getElementById('distanceFilter').addEventListener('input', e => {
            document.getElementById('distanceValue').textContent = e.target.value;
        });

        populateGymsList();

        <?php if (empty($maps_api_key)): ?>
        // Mapa desativado — lista já populada acima
        <?php endif; ?>
    </script>

    <?php include '../includes/footer.php'; ?>
</body>
</html>
