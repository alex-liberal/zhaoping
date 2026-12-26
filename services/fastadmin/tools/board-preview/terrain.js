// 蓝色总览使用真实挤出网格与正交相机。无 WebGL 2、上下文丢失时回到二维绘制。
import {WebGLRenderer,Scene,OrthographicCamera,Group,ExtrudeGeometry,Shape,Mesh,
    MeshPhongMaterial,LineLoop,LineBasicMaterial,Vector2,Vector3,BufferGeometry,
    CanvasTexture,SRGBColorSpace,DirectionalLight,HemisphereLight,Raycaster} from 'three';

window.createTerrain=function({canvas,areas,project,base,fallback}){
    const gl=canvas.getContext('webgl2',{alpha:true,antialias:true,powerPreference:'low-power'});
    if(!gl)return null;
    const renderer=new WebGLRenderer({canvas,context:gl,alpha:true});
    renderer.setClearColor(0,0);
    const scene=new Scene(),camera=new OrthographicCamera(-450,450,325,-325,1,3000);
    camera.position.z=1500;
    camera.updateMatrixWorld();
    const platform=new Group(),slope=.84, pitch=Math.cos(slope);
    scene.add(platform,new HemisphereLight(0xe8fbff,0x464cbb,1.68));
    const sun=new DirectionalLight(0xd7feff,1.88);
    sun.position.set(-460,420,660);
    scene.add(sun);
    const rim=new DirectionalLight(0x41caff,2.6);
    rim.position.set(350,-490,170);
    scene.add(rim);
    const layer=()=>document.createElement('canvas').getContext('2d');
    const background=layer(),surface=layer();
    const texture=new CanvasTexture(surface.canvas);
    texture.colorSpace=SRGBColorSpace;
    const side=new MeshPhongMaterial({color:0x074bab,shininess:48,specular:0x3cd5ff});
    const seam=new LineBasicMaterial({color:0x69eaff});
    const edge=new LineBasicMaterial({color:0x1e7dff});
    const meshes=[];
    // 将屏幕投影反变换到地图平面，保持同一份轮廓与 Canvas 降级版的对应关系。
    const plane=(x,y)=>new Vector3(x-450,(325-y)/pitch,0);
    const plates=areas.map((a,i)=>{
        const group=new Group();
        const cap=new MeshPhongMaterial({map:texture,shininess:19,specular:0x1e6488});
        const border=new LineBasicMaterial({color:0xddffff});
        for(const polygon of a.rings){
            const points=polygon.map(point=>plane(...project(point)));
            const shape=new Shape(points.map(v=>new Vector2(v.x,v.y)));
            const geo=new ExtrudeGeometry(shape,{depth:43,bevelEnabled:false});
            const {position,uv}=geo.attributes;
            for(let k=0;k<position.count;k++){
                uv.setXY(k,(position.getX(k)+450)/900,(position.getY(k)*pitch+325)/650);
            }
            const mesh=new Mesh(geo,[cap,side]);
            mesh.userData.index=i;
            mesh.position.z=-43;
            group.add(mesh);meshes.push(mesh);
            for(const z of [1,-5,-36,-43]){
                const line=new LineLoop(new BufferGeometry().setFromPoints(points),z===1?border:z===-36?seam:edge);
                line.position.z=z;group.add(line);
            }
        }
        platform.add(group);
        return {group,cap,border,point:plane(a.x,a.y)};
    });
    const ray=new Raycaster(),temp=new Vector3();
    let previous=-1;
    canvas.addEventListener('webglcontextlost',()=>{canvas.hidden=true;fallback();},{once:true});
    return {
        // 底盘和地表分开缓存。仅在画布宽度或统计指标变化时更新纹理。
        begin(){
            const {width,height}=base.canvas;
            if(canvas.width!==width||canvas.height!==height){
                // WebGL 的纹理存储尺寸固定，重用旧存储会在切换全屏时出现错位。
                texture.dispose();
                renderer.setSize(width,height,false);
            }
            for(const c of [background,surface]){
                if(c.canvas.width!==width)c.canvas.width=width;
                if(c.canvas.height!==height)c.canvas.height=height;
            }
            background.drawImage(base.canvas,0,0);
        },
        finish(){
            surface.clearRect(0,0,canvas.width,canvas.height);
            surface.drawImage(base.canvas,0,0);
            texture.needsUpdate=true;
            previous=-1;
            base.clearRect(0,0,900,650);
            base.drawImage(background.canvas,0,0,900,650);
        },
        render(t,selected,elevate){
            if(t-previous<.049)return;
            previous=t;
            platform.rotation.set(-slope+.022*Math.sin(t*.36),.075*Math.sin(t*.24),.044*Math.sin(t*.31),'YXZ');
            sun.position.x=-360+190*Math.sin(t*.62);
            plates.forEach(({group,cap,border},i)=>{
                const on=i===selected;
                group.position.z=on?elevate*(25+3*Math.sin(1.7*t)):0;
                cap.emissive.setHex(on?0x155778:0x020612);
                border.color.setHex(on?0xffffff:0x64dfff);
            });
            renderer.render(scene,camera);
            return plates.map(({group,point})=>{
                temp.copy(point).applyMatrix4(group.matrixWorld);
                return {x:450+temp.x,y:325-temp.y,lift:0};
            });
        },
        hit(x,y){
            ray.setFromCamera(new Vector2(x/450-1,1-y/325),camera);
            return ray.intersectObjects(meshes,false)[0]?.object.userData.index ?? -1;
        }
    };
};
