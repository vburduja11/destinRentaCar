"""Emerald Coast map for the Delivery page.

Projects real lon/lat (equirectangular, cos 30.35) onto a 1200x640 SVG and smooths coastlines with Catmull-Rom.
  python3 scripts/coast-map.py blade > resources/views/site/partials/coast-map.blade.php
  python3 scripts/coast-map.py figma > coast-map.svg   (static copy for Figma)
"""
import math, sys
W,H=1200,640
LON0,LON1=-86.76,-85.60
K=W/((LON1-LON0)*math.cos(math.radians(30.35)))
LAT1=30.60
def p(lon,lat): return ((lon-LON0)*math.cos(math.radians(30.35))*K, (LAT1-lat)*K)
def smooth(pts,closed=False):
    P=[p(*a) for a in pts]
    n=len(P); d=f"M{P[0][0]:.1f} {P[0][1]:.1f}"
    rng=range(n if closed else n-1)
    for i in rng:
        p0=P[(i-1)%n] if (closed or i>0) else P[i]
        p1=P[i]; p2=P[(i+1)%n]
        p3=P[(i+2)%n] if (closed or i+2<n) else p2
        c1=(p1[0]+(p2[0]-p0[0])/6,p1[1]+(p2[1]-p0[1])/6)
        c2=(p2[0]-(p3[0]-p1[0])/6,p2[1]-(p3[1]-p1[1])/6)
        d+=f"C{c1[0]:.1f} {c1[1]:.1f} {c2[0]:.1f} {c2[1]:.1f} {p2[0]:.1f} {p2[1]:.1f}"
    return d+("Z" if closed else "")
def smooth_px(P):
    n=len(P); d=f"M{P[0][0]:.1f} {P[0][1]:.1f}"
    for i in range(n-1):
        p0=P[i-1] if i>0 else P[i]; p1=P[i]; p2=P[i+1]; p3=P[i+2] if i+2<n else p2
        c1=(p1[0]+(p2[0]-p0[0])/6,p1[1]+(p2[1]-p0[1])/6); c2=(p2[0]-(p3[0]-p1[0])/6,p2[1]-(p3[1]-p1[1])/6)
        d+=f"C{c1[0]:.1f} {c1[1]:.1f} {c2[0]:.1f} {c2[1]:.1f} {p2[0]:.1f} {p2[1]:.1f}"
    return d
coast=[(-86.80,30.400),(-86.70,30.399),(-86.62,30.397),(-86.56,30.394),(-86.515,30.391),(-86.47,30.384),(-86.42,30.379),(-86.37,30.374),(-86.30,30.366),(-86.22,30.352),(-86.14,30.322),(-86.07,30.292),(-86.00,30.268),(-85.92,30.236),(-85.85,30.203),(-85.78,30.163),(-85.735,30.122),(-85.70,30.095),(-85.62,30.050),(-85.55,30.02)]
land="M"+f"{p(-86.80,30.40)[0]:.1f} {p(-86.80,30.40)[1]:.1f}"
landd=smooth(coast)+f"L{W+60} {p(-85.55,30.02)[1]:.1f}L{W+60} -60L-60 -60L-60 {p(-86.80,30.40)[1]:.1f}Z"
bay=[(-86.62,30.414),(-86.595,30.432),(-86.56,30.452),(-86.52,30.468),(-86.495,30.497),(-86.46,30.492),(-86.40,30.481),(-86.33,30.471),(-86.25,30.466),(-86.18,30.476),(-86.12,30.470),(-86.075,30.442),(-86.11,30.412),(-86.20,30.404),(-86.30,30.400),(-86.38,30.404),(-86.45,30.404),(-86.495,30.408),(-86.52,30.401),(-86.56,30.406),(-86.60,30.409)]
sound=[(-86.80,30.404),(-86.70,30.404),(-86.62,30.405),(-86.615,30.413),(-86.70,30.413),(-86.80,30.414)]
westbay=[(-85.93,30.288),(-85.86,30.307),(-85.80,30.326),(-85.75,30.316),(-85.72,30.276),(-85.70,30.222),(-85.665,30.182),(-85.635,30.158),(-85.65,30.130),(-85.705,30.118),(-85.735,30.135),(-85.755,30.165),(-85.79,30.195),(-85.845,30.240),(-85.90,30.272)]
pass_=[(-86.515,30.391),(-86.515,30.402)]
us98=[(-86.80,30.410),(-86.62,30.408),(-86.52,30.397),(-86.45,30.393),(-86.37,30.386),(-86.30,30.380),(-86.22,30.372),(-86.12,30.362),(-86.02,30.315),(-85.93,30.262),(-85.84,30.222),(-85.76,30.188),(-85.68,30.160)]
midbay=[(-86.44,30.394),(-86.44,30.484)]
places={'office':(-86.389,30.384),'dts':(-86.4715,30.4001),'vps':(-86.5254,30.4832),'ecp':(-85.7956,30.3571)}
routes={
 'dts':[(-86.389,30.384),(-86.43,30.391),(-86.46,30.394),(-86.4715,30.4001)],
 'vps':[(-86.389,30.384),(-86.42,30.391),(-86.44,30.396),(-86.44,30.440),(-86.44,30.482),(-86.48,30.489),(-86.5254,30.4832)],
 'ecp':[(-86.389,30.384),(-86.30,30.380),(-86.20,30.371),(-86.12,30.362),(-86.02,30.318),(-85.93,30.262),(-85.885,30.245),(-85.872,30.29),(-85.855,30.335),(-85.82,30.352),(-85.7956,30.3571)],
}
towns=[('Fort Walton Beach',-86.635,30.44,'start'),('Destin',-86.50,30.372,'middle'),('Niceville',-86.48,30.525,'middle'),('Santa Rosa Beach',-86.22,30.335,'middle'),('Freeport',-86.14,30.50,'middle'),('Seaside',-86.11,30.29,'end'),('Panama City Beach',-85.86,30.185,'end'),('Panama City',-85.66,30.205,'end')]
def pt(c): x,y=p(*c); return f"{x:.1f}",f"{y:.1f}"
def slug(n): return n.lower().replace(' ','-')
ANCH={n.lower():a for n,_,_,a in towns}
def dot(lon,lat):
    # Park beside the town's dot, away from its label (labels sit above, or to the right/left).
    x,y=p(lon,lat); y-=4
    t=next((n for n,lo,la,_ in towns if (lo,la)==(lon,lat)),None); a=ANCH.get(t.lower(),'middle') if t else 'middle'
    return (x,y+13) if a=='middle' else (x-14,y) if a=='start' else (x+14,y)
O=places['office']
E=[(-86.37,30.386),(-86.30,30.380),(-86.22,30.372),(-86.12,30.362),(-86.02,30.315),(-85.93,30.262)]   # US 98 east of the office
# Every drive starts at our Miramar Beach office and follows the roads (US 98, Mid-Bay Bridge, US 331, SR 79).
drives={
 'office':[p(*O),p(-86.383,30.380),p(-86.389,30.3765),p(-86.395,30.380),p(*O)],
 **{k:[p(*c) for c in v] for k,v in routes.items()},
 'fort-walton-beach':[p(*O),p(-86.45,30.393),p(-86.52,30.397),p(-86.62,30.408)]+[dot(-86.635,30.44)],
 'destin':[p(*O),p(-86.45,30.393),p(-86.485,30.392),dot(-86.50,30.372)],
 'niceville':[p(*O),p(-86.42,30.391),p(-86.44,30.396),p(-86.44,30.440),p(-86.44,30.482),p(-86.465,30.505),dot(-86.48,30.525)],
 'santa-rosa-beach':[p(*O)]+[p(*c) for c in E[:3]]+[dot(-86.22,30.335)],
 'freeport':[p(*O)]+[p(*c) for c in E[:3]]+[p(-86.135,30.368),p(-86.135,30.43),p(-86.138,30.475),dot(-86.14,30.50)],
 'seaside':[p(*O)]+[p(*c) for c in E[:4]]+[p(-86.115,30.325),dot(-86.11,30.29)],
 'panama-city-beach':[p(*O)]+[p(*c) for c in E]+[p(-85.885,30.236),dot(-85.86,30.185)],
 'panama-city':[p(*O)]+[p(*c) for c in E]+[p(-85.84,30.222),p(-85.76,30.188),p(-85.70,30.172),dot(-85.66,30.205)],
 'gulf':[p(*O),p(-86.389,30.379),p(-86.389,30.3755)],
 'bay':[p(*O),p(-86.37,30.386),p(-86.345,30.390),p(-86.33,30.399)],
 'west-bay':[p(*c) for c in routes['ecp'][:7]]+[p(-85.893,30.262)],
 'us98':[p(*O)]+[p(*c) for c in E[:3]]+[p(-86.15,30.365)],
 'custom':[p(*O)]+[p(*c) for c in E[:2]]+[p(-86.26,30.376),p(-86.25,30.362)],
}
needs={'dts':'dts','vps':'vps','ecp':'ecp','west-bay':'ecp','custom':'custom'}   # drives that only exist when the place is offered
def hit(key,label,inner,w,h,cx,cy,extra=''):
    # A focusable, clickable place: drives the car there from the office (blade only).
    if mode!='blade': return inner
    return (f'<g class="drc-map-hit" role="button" tabindex="0" aria-label="Drive from our office to {label}" @click="go(\'{key}\')" '
            f'@keydown.enter.prevent="go(\'{key}\')" @keydown.space.prevent="go(\'{key}\')" :class="{{ \'is-target\': target === \'{key}\' }}"{extra}>'
            f'<rect class="drc-map-hitbox" x="{cx-w/2:.1f}" y="{cy-h/2:.1f}" width="{w:.1f}" height="{h:.1f}" rx="{h/2:.1f}" fill="#ffffff" fill-opacity="0"/>{inner}</g>')
mode=sys.argv[1]
GULF='var(--color-gulf)' if mode=='blade' else '#00D1A8'
out=[]
A=lambda s:out.append(s)
A((f'<svg viewBox="{{{{ $view ?? \'0 0 {W} {H}\' }}}}" fill="none" ' if mode=='blade' else f'<svg viewBox="0 0 {W} {H}" fill="none" ')+("{{ $attributes->merge(['role' => 'group', 'aria-labelledby' => 'drc-map-title']) }}" if mode=='blade' else f'width="{W}" height="{H}" xmlns="http://www.w3.org/2000/svg"')+'>')
if mode=='blade': A('<title id="drc-map-title">Map of the Emerald Coast from Fort Walton Beach to Panama City, with our Miramar Beach office and the places we meet you</title>')
A('<defs><linearGradient id="drc-gulf-g" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#0d2a2c"/><stop offset="1" stop-color="#081c1e"/></linearGradient>'
  '<pattern id="drc-dots" width="14" height="14" patternUnits="userSpaceOnUse"><circle cx="2" cy="2" r="1" fill="#ffffff" fill-opacity=".05"/></pattern></defs>')
A(f'<rect width="{W}" height="{H}" fill="url(#drc-gulf-g)"/>')
A('<g class="drc-map-swell" stroke="'+GULF+'" stroke-opacity=".14" stroke-width="1.5" stroke-linecap="round">')
for i,y in enumerate([470,520,570,615]):
    seg="".join(f"q30 -10 60 0t60 0" for _ in range(1))
    d=f"M-120 {y}"+"".join(" q40 -9 80 0 t80 0" for _ in range(20))
    A(f'<path class="drc-swell" style="--s:{i}" d="{d}"/>')
A('</g>')
A(f'<path class="drc-map-land" d="{landd}" fill="#1d4f50"/>')
A(f'<path d="{landd}" fill="url(#drc-dots)"/>')
for poly,name in [(bay,'Choctawhatchee Bay'),(sound,'Santa Rosa Sound'),(westbay,'West Bay')]:
    A(f'<path class="drc-map-water" d="{smooth(poly,True)}" fill="#0c2729"/>')
A(f'<path d="{smooth(coast)}" stroke="'+GULF+'" stroke-opacity=".55" stroke-width="2"/>')
x1,y1=pt(pass_[0]);x2,y2=pt(pass_[1]);A(f'<path d="M{x1} {y1}L{x2} {y2}" stroke="#0c2729" stroke-width="5"/>')
A(f'<path d="{smooth(us98)}" stroke="#2f6062" stroke-width="3" stroke-linecap="round"/>')
x1,y1=pt(midbay[0]);x2,y2=pt(midbay[1]);A(f'<path d="M{x1} {y1}L{x2} {y2}" stroke="#2f6062" stroke-width="3" stroke-linecap="round"/>')
sx,sy=pt((-86.15,30.36)); A(hit('us98','US 98',f'<g transform="translate({sx} {float(sy)+2})"><rect x="-17" y="-9" width="34" height="18" rx="9" fill="#2f6062"/><text x="0" y="4" text-anchor="middle" font-size="10" font-weight="600" fill="#CFF3E9" font-family="Geist, sans-serif">US 98</text></g>',44,26,float(sx),float(sy)+2))
# water labels
for key,name,lon,lat,size in [('gulf','Gulf of Mexico',-86.30,30.17,22),('bay','Choctawhatchee Bay',-86.30,30.44,13),('west-bay','West Bay',-85.80,30.28,11)]:
    x,y=pt((lon,lat)); tw=len(name)*size*0.58+24
    if key=='west-bay' and mode=='blade': A("@if (in_array('ecp', $codes, true))")
    A(hit(key,name,f'<text x="{x}" y="{y}" text-anchor="middle" font-size="{size}" font-style="italic" letter-spacing=".08em" fill="#CFF3E9" fill-opacity=".55" font-family="Geist, sans-serif">{name}</text>',tw,size+16,float(x),float(y)-size*0.35))
    if key=='west-bay' and mode=='blade': A('@else'); A(f'<text x="{x}" y="{y}" text-anchor="middle" font-size="{size}" font-style="italic" letter-spacing=".08em" fill="#CFF3E9" fill-opacity=".55" font-family="Geist, sans-serif">{name}</text>'); A('@endif')
for name,lon,lat,anchor in towns:
    x,y=pt((lon,lat)); tx=float(x)+(6 if anchor=="start" else -6 if anchor=="end" else 0); ty=float(y)+(-10 if anchor=="middle" else 0)
    tw=len(name)*7+16; cx=tx+(tw/2-8 if anchor=="start" else -tw/2+8 if anchor=="end" else 0)
    A(hit(slug(name),name,f'<g class="drc-map-town"><circle cx="{x}" cy="{float(y)-4}" r="2.5" fill="#CFF3E9" fill-opacity=".6"/><text x="{float(x)+(6 if anchor=="start" else -6 if anchor=="end" else 0)}" y="{float(y)+(-10 if anchor=="middle" else 0)}" text-anchor="{anchor}" font-size="12" fill="#CFF3E9" fill-opacity=".75" font-family="Geist, sans-serif">{name}</text></g>',tw,28,cx,(ty-4+float(y)-4)/2+ (0 if anchor=='middle' else -2)))
def wrap(code,s):
    A(("@if (in_array('"+code+"', $codes, true))") if mode=='blade' else ''); A(s); A('@endif' if mode=='blade' else '')
ox,oy=pt(places['office'])
for i,(code,pts) in enumerate(routes.items()):
    ev=' :class="{ \'is-active\': active === \''+code+'\', \'is-dim\': active && active !== \''+code+'\' }"' if mode=='blade' else ''
    wrap(code, f'<path id="drc-route-{code}" class="drc-map-route" pathLength="1" style="--d:{0.6+i*0.25:.2f}s"{ev} d="{smooth(pts)}" stroke="{GULF}" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>')
for key,pts in drives.items():
    path=f'<path id="drc-drive-{key}" class="drc-map-drive" d="{smooth_px(pts)}" stroke="none" fill="none"/>'
    wrap(needs[key],path) if key in needs else A(path)
if mode=='blade':
    A(f'<path class="drc-map-trail" d="M0 0" stroke="{GULF}" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" fill="none"/>')
    sx2,sy2=drives['custom'][-1]
    wrap('custom',f'<g class="drc-map-spot" :class="{{ \'is-on\': target === \'custom\' }}" transform="translate({sx2:.1f} {sy2:.1f})"><circle r="9" fill="none" stroke="#ffffff" stroke-width="2" stroke-dasharray="3 3"/><g transform="translate(0 26)"><rect x="-38" y="-13" width="76" height="26" rx="13" fill="#ffffff"/><text x="0" y="4.5" text-anchor="middle" font-size="12" font-weight="600" fill="#0F1A1C" font-family="Geist, sans-serif">Your spot</text></g></g>')
labels={'office':('Our office','Miramar Beach'),'dts':('DTS',''),'vps':('VPS',''),'ecp':('ECP','')}
for i,(code,c) in enumerate(places.items()):
    x,y=pt(c); off=code=='office'
    ev=' :class="{ \'is-active\': active === \''+code+'\' }"' if mode=='blade' else ''
    lab,sub=labels[code]
    w=180 if off else 50
    ly = float(y)+ (26 if code in ('office',) else -26)
    g=(f'<g class="drc-map-pin" style="--d:{0.15+i*0.2:.2f}s"{ev}>'
       + (f'<circle class="drc-map-halo" cx="{x}" cy="{y}" r="16" fill="{GULF}" fill-opacity=".35"/>' if off else '')
       + f'<circle cx="{x}" cy="{y}" r="{9 if off else 7}" fill="{GULF if off else "#ffffff"}" stroke="{"#ffffff" if off else GULF}" stroke-width="3"/>'
       + f'<g transform="translate({x} {ly:.1f})"><rect x="{-w/2}" y="-13" width="{w}" height="26" rx="13" fill="#ffffff"/><text x="0" y="4.5" text-anchor="middle" font-size="12" font-weight="600" fill="#0F1A1C" font-family="Geist, sans-serif">{lab}{" · "+sub if sub else ""}</text></g></g>')
    names={'office':'our office in Miramar Beach','dts':'DTS airport','vps':'VPS airport','ecp':'ECP airport'}
    g=hit(code,names[code].replace('our office','Our office'),g,w+8,56,float(x),(float(y)+ly)/2) if mode=='blade' else g
    if mode=='blade': g=g.replace('aria-label="Drive from our office to Our office in Miramar Beach"','aria-label="Our office · Miramar Beach, free pickup and return"')
    if off: A(g)
    else: wrap(code,g)
if mode=='blade':
    # The car waits at the office; Alpine `coastDrive` drives it along #drc-drive-{key} (resources/js/site/motion.js).
    A(f'<g class="drc-map-car" transform="translate({ox} {oy})" aria-hidden="true"><circle class="drc-map-car-ping" r="11" fill="{GULF}"/><circle r="11" fill="{GULF}" stroke="#ffffff" stroke-width="2.5"/><path d="M-5 1.5h10M-4 1.5l1.2-3.5h5.6L4 1.5" stroke="#0F1A1C" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></g>')
else:
    x,y=pt((-86.02,30.318)); A(f'<g transform="translate({x} {y})"><circle r="11" fill="{GULF}" stroke="#ffffff" stroke-width="2.5"/><path d="M-5 1.5h10M-4 1.5l1.2-3.5h5.6L4 1.5" stroke="#0F1A1C" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></g>')
# compass
A(f'<g transform="translate({W-44} 44)" fill="#CFF3E9" fill-opacity=".7"><path d="M0 -16L5 0H-5Z"/><text y="18" text-anchor="middle" font-size="10" font-weight="600" font-family="Geist, sans-serif">N</text></g>')
A('</svg>')
s="\n".join(l for l in out if l!='')
if mode=='blade':
    s=("{{--\n  Emerald Coast map, drawn from real coordinates (Figma \"Delivery · Coast map\"). Generated by scripts/coast-map.py (python3 scripts/coast-map.py blade); edit the script, not this file.\n"
       "  Pins and routes follow rule 15 places ($codes). Alpine `active` highlights one route; `target` is where the car went.\n"
       "  Every town, airport, water label and US 98 is a button: the car drives there from our Miramar Beach office (Alpine `coastDrive`).\n"
       "  Motion: pins drop, routes draw from the office, the car drives on click, the Gulf swells. Reduced motion: the car jumps there.\n--}}\n"
       "@props(['codes' => [], 'view' => null]) {{-- view: an optional viewBox that zooms in on part of the coast --}}\n")+s
print(s)
