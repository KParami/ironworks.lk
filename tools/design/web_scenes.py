import sys; sys.path.insert(0, __import__('os').path.dirname(__file__))
from web_scene_lib import *
OUT=__import__('os').path.join(__import__('os').path.dirname(__file__),'..','..','backend','public','img','site'); import os; os.makedirs(OUT,exist_ok=True)
DARK=(14,16,26)
def base(W,H,sun=(0.7,0.62),warm=True):
    if warm: img=sky(W,H,(20,30,56),(112,84,100),(244,162,96),sun=sun,sun_r=0.30,sun_col=(255,216,156),sun_strength=0.95)
    else: img=sky(W,H,(16,26,46),(52,74,110),(150,170,196),sun=sun,sun_r=0.35,sun_col=(220,230,245),sun_strength=0.6)
    # far city
    H_,W_=img.shape[:2]; m=mask(H_,W_); x=0
    while x<W_:
        bw=rng.integers(30,90); bh=rng.integers(30,160)
        cv2.rectangle(m,(int(x),int(H_*0.74-bh)),(int(x+bw),H_),255,-1); x+=bw+rng.integers(0,14)
    img=haze(blur(m,7),img,(140,108,124) if warm else (96,112,140),0.45)
    return img
def ground(img,y,col=(22,22,32)):
    H,W=img.shape[:2]; m=mask(H,W); cv2.rectangle(m,(0,y),(W,H),255,-1); return haze(m,img,col,1.0)
def sil(img,m,a=0.96,b=3,col=DARK): return haze(blur(m,b),img,col,a)
def sparks(img,cx,cy,n=60,spread=90):
    H,W=img.shape[:2]; yy,xx=np.mgrid[0:H,0:W]
    d=np.sqrt((xx-cx)**2+(yy-cy)**2); g=np.exp(-(d/22)**2)[...,None]; img=img*(1-g)+np.array([255,236,180])*g
    g2=np.exp(-(d/120)**2)[...,None]*0.35; img=img*(1-g2)+np.array([255,170,90])*g2
    for k in range(n):
        a=rng.uniform(-math.pi*0.95,-math.pi*0.05) if rng.random()<0.5 else rng.uniform(0.1,math.pi*0.6)
        L=rng.uniform(15,spread); p1=(int(cx+math.cos(a)*L),int(cy+math.sin(a)*L))
        s=mask(H,W); cv2.line(s,(int(cx),int(cy)),p1,255,1,cv2.LINE_AA); img=haze(s,img,(255,206,120),0.85)
    return img
def finish(img,name,q=82):
    save(grain(vignette(img,0.45),5),f'{OUT}/{name}.jpg',q)

# HERO
W,H=1920,1080
img=base(W,H,sun=(0.74,0.64))
gy=int(H*0.82); img=ground(img,gy)
# far crane (lighter)
m=mask(H,W); cx=int(W*0.30); top=int(H*0.22)
cv2.rectangle(m,(cx-5,top),(cx+5,gy),255,-1); cv2.rectangle(m,(int(W*0.12),top-5),(int(W*0.45),top+5),255,-1)
img=sil(img,m,0.55,3,(60,52,70))
# main frame
m=mask(H,W); x0,x1=int(W*0.40),int(W*0.86); floors=8; fh=70; cols=8
for i in range(cols):
    x=int(x0+(x1-x0)*i/(cols-1)); cv2.rectangle(m,(x-6,gy-floors*fh),(x+6,gy),255,-1)
for f in range(floors+1):
    y=gy-f*fh; cv2.rectangle(m,(x0-8,y-5),(x1+8,y+3),255,-1)
for i in range(0,cols-1):
    for f in range(0,floors):
        if (i+f)%3==0:
            xa=int(x0+(x1-x0)*i/(cols-1)); xb=int(x0+(x1-x0)*(i+1)/(cols-1)); ya=gy-f*fh; yb=gy-(f+1)*fh
            cv2.line(m,(xa,ya),(xb,yb),255,3,cv2.LINE_AA); cv2.line(m,(xb,ya),(xa,yb),255,3,cv2.LINE_AA)
img=sil(img,m)
# main crane
m=mask(H,W); cx=int(W*0.92); ct=int(H*0.10)
cv2.rectangle(m,(cx-8,ct),(cx+8,gy),255,-1)
for y in range(ct,gy,34): cv2.line(m,(cx-8,y),(cx+8,y+34),255,2,cv2.LINE_AA)
cv2.rectangle(m,(int(W*0.50),ct-8),(W,ct+7),255,-1)
for x in range(int(W*0.50),W,30): cv2.line(m,(x,ct+7),(x+15,ct-8),255,2,cv2.LINE_AA)
cv2.rectangle(m,(cx-11,ct-62),(cx+11,ct),255,-1)
cv2.line(m,(cx,ct-62),(int(W*0.55),ct),255,2,cv2.LINE_AA)
hx=int(W*0.62); cv2.line(m,(hx,ct+7),(hx,int(H*0.36)),255,2,cv2.LINE_AA); cv2.rectangle(m,(hx-60,int(H*0.36)),(hx+60,int(H*0.365)),255,-1)
img=sil(img,m)
img=sparks(img,int(W*0.55),gy-3*fh,70,110); img=sparks(img,int(W*0.74),gy-6*fh,40,80)
finish(img,'hero')

W,H=960,640
# SERVICES: sliding gate + welder sparks
img=base(W,H,sun=(0.3,0.6)); gy=int(H*0.80); img=ground(img,gy)
m=mask(H,W); cv2.rectangle(m,(80,gy-260),(110,gy),255,-1); cv2.rectangle(m,(850,gy-260),(880,gy),255,-1)
cv2.rectangle(m,(110,gy-240),(850,gy-228),255,-1); cv2.rectangle(m,(110,gy-20),(850,gy-10),255,-1)
for x in range(130,850,26): cv2.rectangle(m,(x,gy-228),(x+7,gy-20),255,-1)
for x in range(130,850,120): cv2.ellipse(m,(x+60,gy-228),(60,30),0,180,360,255,4,cv2.LINE_AA)
img=sil(img,m); img=sparks(img,470,gy-120,80,120); finish(img,'services')
# HARDWARE: stacked hollow sections ends (squares) and pipes
img=base(W,H,sun=(0.75,0.35),warm=False); img=ground(img,int(H*0.85),(26,30,40))
m=mask(H,W)
for r in range(6):
    for c in range(9-r%2):
        x=120+c*80+(40 if r%2 else 0); y=int(H*0.80)-r*70
        cv2.circle(m,(x,y),34,255,-1)
inner=mask(H,W)
for r in range(6):
    for c in range(9-r%2):
        x=120+c*80+(40 if r%2 else 0); y=int(H*0.80)-r*70
        cv2.circle(inner,(x,y),24,255,-1)
img=sil(img,m,0.95,3,(34,40,54)); img=haze(blur(inner,3),img,(8,10,16),0.9)
# rim light
rim=mask(H,W)
for r in range(6):
    for c in range(9-r%2):
        x=120+c*80+(40 if r%2 else 0); y=int(H*0.80)-r*70
        cv2.ellipse(rim,(x,y),(34,34),0,200,320,255,2,cv2.LINE_AA)
img=haze(blur(rim,3),img,(170,196,230),0.7); finish(img,'hardware')
# MACHINES: excavator
img=base(W,H,sun=(0.25,0.58)); gy=int(H*0.80); img=ground(img,gy)
m=mask(H,W)
cv2.rectangle(m,(300,gy-60),(620,gy-10),255,-1)          # tracks
for x in range(320,620,40): cv2.circle(m,(x,gy-35),20,0,-1)
cv2.rectangle(m,(300,gy-60),(620,gy-50),255,-1); cv2.rectangle(m,(300,gy-20),(620,gy-10),255,-1)
pts=np.array([[340,gy-60],[600,gy-60],[600,gy-150],[520,gy-200],[400,gy-200],[340,gy-140]],np.int32); cv2.fillPoly(m,[pts],255,cv2.LINE_AA)
cv2.line(m,(560,gy-170),(720,gy-330),255,30,cv2.LINE_AA); cv2.line(m,(720,gy-330),(800,gy-150),255,22,cv2.LINE_AA)
bucket=np.array([[780,gy-160],[840,gy-120],[820,gy-70],[760,gy-90]],np.int32); cv2.fillPoly(m,[bucket],255,cv2.LINE_AA)
win=mask(H,W); cv2.rectangle(win,(420,gy-190),(500,gy-140),255,-1)
img=sil(img,m); img=haze(win,img,(240,170,100),0.55)
# dirt pile
pile=mask(H,W); cv2.ellipse(pile,(820,gy),(140,60),0,180,360,255,-1); img=sil(img,pile,0.9,9,(30,26,30)); finish(img,'machines')
# WORKERS: scaffold with two figures
img=base(W,H,sun=(0.62,0.55)); gy=int(H*0.86); img=ground(img,gy)
m=mask(H,W)
for x in (140,380,620,860): cv2.rectangle(m,(x-5,90),(x+5,gy),255,-1)
for y in (gy-160,gy-330): cv2.rectangle(m,(120,y-6),(880,y+6),255,-1)
for x in (140,380,620):
    cv2.line(m,(x,gy),(x+240,gy-160),255,3,cv2.LINE_AA); cv2.line(m,(x,gy-160),(x+240,gy-330),255,3,cv2.LINE_AA)
def person(m,x,y,s=1.0,arm=0):
    cv2.circle(m,(x,int(y-112*s)),int(15*s),255,-1)                       # head
    cv2.ellipse(m,(x,int(y-122*s)),(int(19*s),int(12*s)),0,180,360,255,-1)  # hard hat
    cv2.rectangle(m,(x-int(23*s),int(y-127*s)),(x+int(23*s),int(y-121*s)),255,-1)
    cv2.rectangle(m,(x-int(19*s),int(y-96*s)),(x+int(19*s),int(y-40*s)),255,-1)   # body
    cv2.line(m,(x-int(9*s),int(y-42*s)),(x-int(14*s),y),255,int(13*s),cv2.LINE_AA); cv2.line(m,(x+int(9*s),int(y-42*s)),(x+int(16*s),y),255,int(13*s),cv2.LINE_AA)
    cv2.line(m,(x-int(17*s),int(y-90*s)),(x-int(40*s),int(y-55*s+arm)),255,int(11*s),cv2.LINE_AA)
    cv2.line(m,(x+int(17*s),int(y-90*s)),(x+int(44*s),int(y-120*s)),255,int(11*s),cv2.LINE_AA)
person(m,300,gy-336); person(m,560,gy-166,1.0,10); person(m,760,gy,1.05)
img=sil(img,m); finish(img,'workers')
# WAREHOUSES: industrial building with roller doors, interior glow
img=base(W,H,sun=(0.8,0.5),warm=False); gy=int(H*0.84); img=ground(img,gy,(24,28,38))
m=mask(H,W); pts=np.array([[90,gy],[90,gy-250],[480,gy-330],[870,gy-250],[870,gy]],np.int32); cv2.fillPoly(m,[pts],255,cv2.LINE_AA)
img=sil(img,m,0.97,3,(28,34,48))
doors=mask(H,W)
for x in (170,400,630): cv2.rectangle(doors,(x,gy-170),(x+160,gy),255,-1)
img=haze(doors,img,(248,196,120),0.9)
lines=mask(H,W)
for x in (170,400,630):
    for y in range(gy-170,gy,10): cv2.line(lines,(x,y),(x+160,y),255,1)
img=haze(lines,img,(170,110,60),0.5)
glow=mask(H,W)
for x in (170,400,630): cv2.rectangle(glow,(x-20,gy-10),(x+180,H),255,-1)
img=haze(blur(glow,61),img,(250,190,110),0.35)
ridge=mask(H,W); cv2.line(ridge,(90,gy-250),(480,gy-330),255,3,cv2.LINE_AA); cv2.line(ridge,(480,gy-330),(870,gy-250),255,3,cv2.LINE_AA)
img=haze(ridge,img,(150,170,200),0.6); finish(img,'warehouses')
# JOBS: blueprint drawing (plan lines) on dark blue paper with ruler
img=np.zeros((H,W,3),np.float32)+np.array([30,58,96],float)
img=sky(W,H,(26,52,92),(32,62,104),(24,46,82),sun=(0.3,0.3),sun_r=0.6,sun_col=(52,92,140),sun_strength=0.6)
m=mask(H,W)
for x in range(0,W,32): cv2.line(m,(x,0),(x,H),255,1)
for y in range(0,H,32): cv2.line(m,(0,y),(W,y),255,1)
img=haze(m,img,(70,110,160),0.25)
d=mask(H,W)
cv2.rectangle(d,(140,140),(700,480),255,3,cv2.LINE_AA); cv2.line(d,(140,300),(420,300),255,3); cv2.line(d,(420,140),(420,480),255,3)
cv2.line(d,(420,380),(700,380),255,3); cv2.ellipse(d,(420,300),(60,60),0,0,90,255,2,cv2.LINE_AA); cv2.ellipse(d,(560,380),(50,50),0,180,270,255,2,cv2.LINE_AA)
for x in range(140,701,70): cv2.line(d,(x,120),(x,130),255,2)
cv2.line(d,(140,125),(700,125),255,1)
img=haze(blur(d,1),img,(220,236,255),0.85)
ruler=mask(H,W); cv2.fillPoly(ruler,[np.array([[520,600],[900,330],[930,370],[550,640]],np.int32)],255,cv2.LINE_AA)
img=haze(ruler,img,(236,156,72),0.95)
ticks=mask(H,W)
for k in range(0,20): 
    t=k/20; x=int(520+t*380); y=int(600-t*270); cv2.line(ticks,(x,y),(x+10,y+14),255,2,cv2.LINE_AA)
img=haze(ticks,img,(90,50,20),0.8); finish(img,'jobs')
