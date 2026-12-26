// 蓝色总览使用真实挤出网格与正交相机。无 WebGL 2、上下文丢失时回到二维绘制。
import {WebGLRenderer,Scene,OrthographicCamera,Group,ExtrudeGeometry,Shape,Mesh,
    Points,InterleavedBuffer,InterleavedBufferAttribute,DynamicDrawUsage,AdditiveBlending,ShaderMaterial,MeshPhongMaterial,LineLoop,LineBasicMaterial,Vector2,Vector3,BufferGeometry,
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
    // 高画质水晶侧壁：沿高度分层，以视角和灯带位置计算蓝色折射亮边。
    // 节能时直接使用常规材质，无额外后处理或第二套渲染器。
    const glass=new ShaderMaterial({
        uniforms:{clock:{value:0}},
        vertexShader:`
            varying vec3 localPos; varying vec3 normalV;
            void main(){
                localPos=position; normalV=normalMatrix*normal;
                gl_Position=projectionMatrix*modelViewMatrix*vec4(position,1.);
            }`,
        fragmentShader:`
            uniform float clock;
            varying vec3 localPos; varying vec3 normalV;
            void main(){
                float z=clamp(localPos.z/43.,0.,1.);
                float fresnel=pow(1.-abs(normalize(normalV).z),2.);
                float wave=pow(.5+.5*cos(localPos.x*.021+localPos.y*.007-clock*.68),6.);
                float stripe=exp(-abs(z-.14)*62.)+.46*exp(-abs(z-.82)*45.);
                vec3 crystal=mix(vec3(.008,.042,.19),vec3(.012,.31,.65),pow(z,2.3));
                crystal+=vec3(.018,.32,.43)*(.32*fresnel+.85*wave);
                crystal+=vec3(.12,.64,.91)*(stripe+.12*sin(z*64.)*wave);
                gl_FragColor=vec4(crystal,.92);
            }`,
        transparent:true,depthWrite:true
    });
    let economy=false;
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
    // 点云和地图不同时提交，复用原上下文和动态缓冲，切换节能或片段结束立即释放资源。
    let previous=-1,cloudScene,stars,stream;
    function releaseCloud(){
        if(!stars)return;
        stars.geometry.dispose();
        stars.material.dispose();
        cloudScene=stars=stream=null;
        renderer.clear();
        previous=-1;
    }
    canvas.addEventListener('webglcontextlost',()=>{canvas.hidden=true;fallback();},{once:true});
    return {
        // 底盘和地表分开缓存。仅在画布宽度或统计指标变化时更新纹理。
        releaseCloud,
        cloud(values,n,width,height){
            if(canvas.width!==width||canvas.height!==height)renderer.setSize(width,height,false);
            if(!stars){
                cloudScene=new Scene();
                stream=new InterleavedBuffer(values,7).setUsage(DynamicDrawUsage);
                const geo=new BufferGeometry();
                geo.setAttribute('position',new InterleavedBufferAttribute(stream,3,0));
                geo.setAttribute('tint',new InterleavedBufferAttribute(stream,4,3));
                const mat=new ShaderMaterial({
                    transparent:true,depthWrite:false,depthTest:false,blending:AdditiveBlending,
                    vertexShader:`attribute vec4 tint; varying vec4 col;
                        void main(){gl_Position=vec4(position.xy,0.,1.); gl_PointSize=position.z; col=tint;}`,
                    fragmentShader:`varying vec4 col; void main(){
                        vec2 d=(gl_PointCoord-.5)*2.;
                        float a=max(0.,1.-dot(d,d));
                        gl_FragColor=vec4(col.rgb,col.a*a*a);
                    }`
                });
                stars=new Points(geo,mat);
                stars.frustumCulled=false;
                cloudScene.add(stars);
            }
            stream.needsUpdate=true;
            stars.geometry.setDrawRange(0,n);
            renderer.render(cloudScene,camera);
            previous=-1;
        },
        begin(eco){
            economy=eco;
            for(const mesh of meshes)mesh.material[1]=eco?side:glass;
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
            if(t-previous<(economy ? .046:.015))return;
            glass.uniforms.clock.value=t;
            previous=t;
            platform.rotation.set(-slope+.022*Math.sin(t*.36),.075*Math.sin(t*.24),.044*Math.sin(t*.31),'YXZ');
            sun.position.x=-360+190*Math.sin(t*.62);
            platform.position.z=0;
            const zoom=economy?1:1+.018*elevate;
            platform.scale.setScalar(zoom);
            platform.position.x=-(plates[selected].point.x)*(zoom-1);
            platform.position.y=economy?0:4*Math.sin(.89*t);
            plates.forEach(({group,cap,border},i)=>{
                const on=i===selected;
                group.position.z=on?elevate*(25+3*Math.sin(1.7*t)):0;
                cap.emissive.setHex(on?0x155778:0x020612);
                cap.shininess=economy?19:44;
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