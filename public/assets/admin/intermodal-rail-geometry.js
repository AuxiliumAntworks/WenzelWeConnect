'use strict';
// Same completeness threshold as IntermodalRailGeometry; does not fabricate intermediate points.
window.WIntermodalRailGeometry={split(coords){
 const parts=[];const gaps=[];let part=[];let previous;
 const km=(a,b)=>{const r=Math.PI/180,lat=(b[0]-a[0])*r,lon=(b[1]-a[1])*r;return 12742*Math.asin(Math.min(1,Math.sqrt(Math.sin(lat/2)**2+Math.cos(a[0]*r)*Math.cos(b[0]*r)*Math.sin(lon/2)**2)));};
 for(const point of coords){
  if(!Array.isArray(point)||point.length<2||!point.slice(0,2).every(Number.isFinite)||Math.abs(point[0])>90||Math.abs(point[1])>180){if(part.length)parts.push(part);part=[];previous=undefined;gaps.push({point:null,km:null});continue;}
  if(previous&&km(previous,point)>5){parts.push(part);gaps.push({from:previous,to:point,km:km(previous,point)});part=[];}
  part.push(point);previous=point;
 }
 if(part.length)parts.push(part);return {parts:parts.filter(p=>p.length>=2),gaps};
}};
