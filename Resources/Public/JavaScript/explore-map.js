/**
 * polski.berlin - TYPO3 Extension
 *
 * Author: Dipl.-Inform. Michał Murawicki
 * Rights holder: Roter Ballonchen-Club e.V.
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 *
 * Oprogramowanie powstało w ramach projektu
 * "polski.berlin - Informacyjny portal polonijny
 * dla Polaków w Berlinie (2026)".
 *
 * Utwór powstał w ramach zlecania przez Kancelarię
 * Senatu realizacji zadań w zakresie opieki nad
 * Polonią i Polakami za granicą w 2026 roku.
 *
 * Projekt współfinansowany ze środków Kancelarii
 * Senatu RP za pośrednictwem Fundacji Wolność
 * i Demokracja, w ramach konkursu
 * "Senat - Polonia 2026".
 */
export async function createCatalogMap(root, actions) {
    const box = root.querySelector('[data-area]');
    const message = root.querySelector('[data-map-status]');
    const surface = root.querySelector('[data-map]');
    const fallback = 'Podkład mapy jest niedostępny. Możesz korzystać z listy wyników.';
    let lib, map, popup, loaded = false, groups = new Map(), points = [];
    let lastBox = actions.current(), timer;
    let sourceSignature = '';
    const labels = {event:'Wydarzenie',organization:'Organizacja',place:'Miejsce'};
    const sourceId = 'pb-locations';
    function coordinates(value) {
        return value.split(',').map(Number);
    }
    function restore(value) {
        if (value === lastBox) return;
        lastBox = value;
        clearTimeout(timer);
        if (value && map) map.fitBounds(coordinates(value), {duration:0}, {pbRestore:true});
    }
    function update(features) {
        points = features;
        groups = new Map();
        for (const item of features) {
            const key = item.longitude + ',' + item.latitude;
            if (!groups.has(key)) groups.set(key,[]);
            groups.get(key).push(item);
        }
        if (!loaded) return;
        const signature = JSON.stringify(features);
        if (signature === sourceSignature) return;
        sourceSignature = signature;
        popup?.remove();
        const geo = Array.from(groups, ([key,items]) => ({
            type:'Feature',geometry:{type:'Point',coordinates:coordinates(key)},
            properties:{key,kind:items.every(item => item.type === items[0].type) ? items[0].type : 'mixed',entries:items.length}
        }));
        map.getSource(sourceId).setData({type:'FeatureCollection',features:geo});
    }
    function preview(key) {
        const items = groups.get(key) || [];
        if (!items.length) return;
        const panel = document.createElement('div');
        panel.className = 'pb-popup';
        const heading = document.createElement('strong');
        heading.textContent = 'W tej lokalizacji';
        panel.append(heading);
        const seen = new Set();
        for (const item of items) {
            if (seen.has(item.itemId)) continue;
            seen.add(item.itemId);
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = labels[item.type] + ' · ' + item.title;
            button.onclick = () => actions.select(item);
            panel.append(button);
        }
        popup?.remove();
        popup = new lib.Popup({maxWidth:'310px',offset:10}).setLngLat(coordinates(key)).setDOMContent(panel).addTo(map);
        
    }
    function show(id) {
        const item = points.find(i => i.itemId === id);
        if (!item || !loaded) return;
        const xy = [item.longitude,item.latitude];
        map.resize();
        if (!box?.checked) map.easeTo({center:xy,zoom:Math.max(map.getZoom(),14),duration:0});
        preview(xy.join(','));
    }
    function publishBounds() {
        clearTimeout(timer);
        if (!box?.checked) return;
        timer = setTimeout(() => {
            const b = map.getBounds();
            const value = [Math.max(-180,b.getWest()),Math.max(-90,b.getSouth()),Math.min(180,b.getEast()),Math.min(90,b.getNorth())]
                .map(v => v.toFixed(6)).join(',');
            if (box?.checked && value !== actions.current()) {
                lastBox = value;
                actions.bounds(value);
            }
        },300);
    }
    try {
        lib = await import(root.dataset.mapModule);
        map = new lib.Map({container:surface,style:root.dataset.style,center:[13.405,52.52],zoom:9.5,
            locale:{'NavigationControl.ZoomIn':'Powiększ mapę','NavigationControl.ZoomOut':'Pomniejsz mapę','Map.Title':'Mapa Berlina','Popup.Close':'Zamknij podgląd'},renderWorldCopies:false,attributionControl:{compact:false},...(lastBox ? {bounds:coordinates(lastBox)} : {})});
        map.addControl(new lib.NavigationControl({showCompass:false}));
        map.on('error', () => { message.textContent = fallback; });
        map.on('load', () => {
            loaded = true;
            message.textContent = '';
            map.addSource(sourceId,{type:'geojson',data:{type:'FeatureCollection',features:[]},cluster:true,clusterRadius:42,clusterMaxZoom:15,
                clusterProperties:{entries:['+',['get','entries']]}});
            map.addLayer({id:'pb-points',type:'circle',source:sourceId,paint:{
                'circle-radius':['case',['has','point_count'],17,['>', ['get','entries'],1],13,9],
                'circle-color':['case',['has','point_count'],'#414352',['match',['get','kind'],'event','#b71129','organization','#325693','place','#23664f','#634778']],
                'circle-stroke-color':'#fff','circle-stroke-width':2
            }});
            map.addLayer({id:'pb-count',type:'symbol',source:sourceId,filter:['>',['get','entries'],1],layout:{
                'text-font':['Noto Sans Regular'],'text-field':['to-string',['get','entries']],'text-size':11,'text-allow-overlap':true
            },paint:{'text-color':'#fff'}});
            map.on('click','pb-points',async event => {
                const feature = event.features[0];
                if (feature.properties.cluster) {
                    const zoom = await map.getSource(sourceId).getClusterExpansionZoom(feature.properties.cluster_id);
                    map.easeTo({center:feature.geometry.coordinates,zoom});
                } else {
                    preview(feature.properties.key);
                    const items = groups.get(feature.properties.key);
                    if (items?.length && !matchMedia('(max-width:760px)').matches) actions.select(items[0]);
                }
            });
            map.on('mouseenter','pb-points',() => {map.getCanvas().style.cursor='pointer';});
            map.on('mouseleave','pb-points',() => {map.getCanvas().style.cursor='';});
            if (box) box.disabled = false;
            update(points);
            actions.ready();
        });
        map.on('moveend',event => { if (box?.checked && !event.pbRestore) publishBounds(); });
        box?.addEventListener('change',() => {
            if (box?.checked) publishBounds();
            else { clearTimeout(timer); lastBox=null; actions.bounds(null); }
        });
    } catch {
        message.textContent = fallback;
        surface.hidden = true;
        if (box?.checked) {
            if (box) box.disabled = false;
            box.onchange = () => { box.disabled = true; actions.bounds(null); };
        }
    }
    return {update,restore,show,resize:() => map?.resize(),ready:() => loaded};
}
