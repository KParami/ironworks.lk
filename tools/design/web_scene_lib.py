import numpy as np, cv2, math, random
rng = np.random.default_rng(7)
def sky(w,h,top,mid,bot,sun=None,sun_r=0.35,sun_col=(255,190,120),sun_strength=0.9):
    y=np.linspace(0,1,h)[:,None]
    t=np.clip(y,0,1)
    top=np.array(top,float); mid=np.array(mid,float); bot=np.array(bot,float)
    a=np.where(t<0.6,(t/0.6),1.0)[...,None]; b=np.where(t>=0.6,(t-0.6)/0.4,0.0)[...,None]
    img=np.where(t[...,None]<0.6, top*(1-a)+mid*a, mid*(1-b)+bot*b)
    img=np.repeat(img,w,axis=1).astype(np.float32)
    if sun:
        yy,xx=np.mgrid[0:h,0:w]
        d=np.sqrt(((xx-sun[0]*w)/w)**2+((yy-sun[1]*h)/w)**2)
        g=np.exp(-(d/sun_r)**2)[...,None]*sun_strength
        img=img*(1-g)+np.array(sun_col,float)*g
    return img
def grain(img,amt=6):
    n=rng.normal(0,amt,img.shape[:2])[...,None]
    return img+n
def vignette(img,s=0.55):
    h,w=img.shape[:2]; yy,xx=np.mgrid[0:h,0:w]
    d=np.sqrt(((xx-w/2)/(w/2))**2+((yy-h/2)/(h/2))**2)
    return img*(1-s*np.clip(d-0.4,0,1)[...,None]**1.5)
def haze(layer_mask,img,col,alpha):
    m=(layer_mask.astype(np.float32)/255.0)[...,None]*alpha
    return img*(1-m)+np.array(col,float)*m
def save(img,path,q=84):
    out=np.clip(img,0,255).astype(np.uint8)[:,:,::-1]
    cv2.imwrite(path,out,[cv2.IMWRITE_JPEG_QUALITY,q,cv2.IMWRITE_JPEG_PROGRESSIVE,1])
def mask(h,w): return np.zeros((h,w),np.uint8)
def blur(m,k): 
    k=k|1; return cv2.GaussianBlur(m,(k,k),0)
