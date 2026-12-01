#!/usr/bin/env blender -b -P
"""
Blender Python Script: Cricket Cover Drive Animation
Run in Blender: File > Run Script, or CLI: blender -b -P cricket_animation/blender_cricket_shot.py
Outputs: cricket_cover_drive.mp4 (9:16 vertical for Reels/Shorts)
"""

import bpy
import math
import os
from mathutils import Vector, Euler

# ============================================================
# CONFIGURATION
# ============================================================
OUTPUT_PATH = "/tmp/cricket_cover_drive.mp4"
RENDER_WIDTH = 720
RENDER_HEIGHT = 1280  # 9:16 vertical
FPS = 30
FRAME_START = 1
FRAME_END = 90  # 3 seconds at 30fps

# Colors (sRGB)
COLORS = {
    "pitch_green": (0.15, 0.45, 0.15, 1.0),
    "pitch_light": (0.25, 0.55, 0.2, 1.0),
    "stump_wood": (0.8, 0.65, 0.4, 1.0),
    "ball_red": (0.85, 0.15, 0.1, 1.0),
    "ball_white": (0.95, 0.95, 0.92, 1.0),
    "bat_willow": (0.75, 0.6, 0.35, 1.0),
    "bat_handle": (0.3, 0.2, 0.1, 1.0),
    "sky_top": (0.05, 0.1, 0.25, 1.0),
    "sky_bottom": (0.2, 0.35, 0.55, 1.0),
    "ground_dark": (0.08, 0.15, 0.08, 1.0),
}

# ============================================================
# UTILITY FUNCTIONS
# ============================================================
def create_material(name, base_color, roughness=0.5, metallic=0.0, emission=None):
    """Create a PBR material."""
    mat = bpy.data.materials.new(name=name)
    mat.use_nodes = True
    nodes = mat.node_tree.nodes
    links = mat.node_tree.links
    
    # Clear default nodes
    for node in nodes:
        nodes.remove(node)
    
    # Output
    output = nodes.new('ShaderNodeOutputMaterial')
    output.location = (400, 0)
    
    # Principled BSDF
    bsdf = nodes.new('ShaderNodeBsdfPrincipled')
    bsdf.location = (0, 0)
    bsdf.inputs['Base Color'].default_value = base_color
    bsdf.inputs['Roughness'].default_value = roughness
    bsdf.inputs['Metallic'].default_value = metallic
    
    if emission:
        bsdf.inputs['Emission Color'].default_value = emission
        bsdf.inputs['Emission Strength'].default_value = 1.0
    
    links.new(bsdf.outputs['BSDF'], output.inputs['Surface'])
    return mat


def create_collection(name):
    """Create or get a collection."""
    if name in bpy.data.collections:
        coll = bpy.data.collections[name]
    else:
        coll = bpy.data.collections.new(name)
        bpy.context.scene.collection.children.link(coll)
    return coll


def clear_scene():
    """Remove all objects from scene."""
    bpy.ops.object.select_all(action='SELECT')
    bpy.ops.object.delete()
    
    # Clean up orphaned data
    for block in bpy.data.meshes:
        if block.users == 0:
            bpy.data.meshes.remove(block)
    for block in bpy.data.materials:
        if block.users == 0:
            bpy.data.materials.remove(block)
    for block in bpy.data.curves:
        if block.users == 0:
            bpy.data.curves.remove(block)


def set_render_settings():
    """Configure render for 9:16 vertical MP4."""
    scene = bpy.context.scene
    scene.render.engine = 'BLENDER_EEVEE_NEXT'
    scene.render.resolution_x = RENDER_WIDTH
    scene.render.resolution_y = RENDER_HEIGHT
    scene.render.resolution_percentage = 100
    scene.render.fps = FPS
    scene.frame_start = FRAME_START
    scene.frame_end = FRAME_END
    scene.render.image_settings.file_format = 'FFMPEG'
    scene.render.ffmpeg.format = 'MPEG4'
    scene.render.ffmpeg.codec = 'H264'
    scene.render.ffmpeg.constant_rate_factor = 'HIGH'
    scene.render.ffmpeg.ffmpeg_preset = 'GOOD'
    scene.render.filepath = OUTPUT_PATH
    
    # EEVEE settings for quality
    scene.eevee.taa_render_samples = 16
    scene.eevee.use_ssr = True
    scene.eevee.use_ssr_refraction = True
    scene.eevee.shadow_cube_size = '1024'
    scene.eevee.shadow_cascade_size = '1024'
    
    # Color management
    scene.view_settings.view_transform = 'Standard'
    scene.view_settings.look = 'Medium High Contrast'


# ============================================================
# BUILD CRICKET SCENE
# ============================================================
def build_pitch():
    """Create cricket pitch with creases."""
    pitch_coll = create_collection("Pitch")
    
    # Main pitch rectangle (20.12m x 3.05m) - scaled down
    scale = 0.1  # Blender units = meters * 0.1
    pitch_len = 20.12 * scale
    pitch_wid = 3.05 * scale
    
    bpy.ops.mesh.primitive_plane_add(size=1, location=(0, 0, 0))
    pitch = bpy.context.active_object
    pitch.name = "Pitch"
    pitch.scale = (pitch_wid/2, pitch_len/2, 1)
    pitch_coll.objects.link(pitch)
    bpy.context.scene.collection.objects.unlink(pitch)
    
    mat = create_material("PitchMat", COLORS["pitch_green"], roughness=0.85)
    pitch.data.materials.append(mat)
    
    # Add crease lines as thin planes
    crease_positions = [-pitch_len/2, pitch_len/2]  # Bowling & popping creases
    for pos in crease_positions:
        bpy.ops.mesh.primitive_plane_add(size=1, location=(0, pos, 0.002))
        crease = bpy.context.active_object
        crease.name = f"Crease_{pos}"
        crease.scale = (pitch_wid/2, 0.02, 1)
        crease_coll = create_collection("Pitch_Lines")
        crease_coll.objects.link(crease)
        bpy.context.scene.collection.objects.unlink(crease)
        mat_line = create_material("CreaseMat", (1, 1, 1, 1), roughness=0.3, emission=(1, 1, 1, 1))
        crease.data.materials.append(mat_line)
    
    return pitch


def build_stumps(position_x=0, position_y=0, name_suffix=""):
    """Create 3 stumps with 2 bails at given position."""
    stump_coll = create_collection(f"Stumps{name_suffix}")
    stump_height = 0.71 * 0.1  # 71cm
    stump_radius = 0.038 * 0.1  # 3.8cm
    bail_length = 0.11 * 0.1
    
    mat_stump = create_material(f"StumpMat{name_suffix}", COLORS["stump_wood"], roughness=0.6)
    mat_bail = create_material(f"BailMat{name_suffix}", COLORS["stump_wood"], roughness=0.5)
    
    stumps = []
    for i in range(3):
        x_offset = (i - 1) * 0.09 * 0.1  # 9cm apart
        bpy.ops.mesh.primitive_cylinder_add(
            radius=stump_radius, depth=stump_height,
            location=(position_x + x_offset, position_y, stump_height/2)
        )
        stump = bpy.context.active_object
        stump.name = f"Stump_{i}{name_suffix}"
        stump.data.materials.append(mat_stump)
        stump_coll.objects.link(stump)
        bpy.context.scene.collection.objects.unlink(stump)
        stumps.append(stump)
    
    # Bails
    for i in range(2):
        y_offset = (i - 0.5) * 0.01
        bpy.ops.mesh.primitive_cylinder_add(
            radius=0.01 * 0.1, depth=0.11 * 0.1,
            location=(position_x, position_y + y_offset, stump_height + 0.005),
            rotation=(math.pi/2, 0, 0)
        )
        bail = bpy.context.active_object
        bail.name = f"Bail_{i}{name_suffix}"
        bail.data.materials.append(mat_bail)
        stump_coll.objects.link(bail)
        bpy.context.scene.collection.objects.unlink(bail)
    
    return stumps


def build_ball():
    """Create cricket ball."""
    ball_coll = create_collection("Ball")
    
    bpy.ops.mesh.primitive_uv_sphere_add(radius=0.036 * 0.1, location=(0, -5, 0.5))
    ball = bpy.context.active_object
    ball.name = "CricketBall"
    ball.data.materials.append(create_material("BallMat", COLORS["ball_red"], roughness=0.3, metallic=0.1))
    ball_coll.objects.link(ball)
    bpy.context.scene.collection.objects.unlink(ball)
    
    # Seam (torus around equator)
    bpy.ops.mesh.primitive_torus_add(
        major_radius=0.036 * 0.1, minor_radius=0.002 * 0.1,
        location=(0, -5, 0.5)
    )
    seam = bpy.context.active_object
    seam.name = "BallSeam"
    seam.data.materials.append(create_material("SeamMat", COLORS["ball_white"], roughness=0.2))
    ball_coll.objects.link(seam)
    bpy.context.scene.collection.objects.unlink(seam)
    seam.parent = ball
    
    return ball, seam


def build_bat():
    """Create cricket bat."""
    bat_coll = create_collection("Bat")
    
    # Bat blade
    bpy.ops.mesh.primitive_cube_add(size=1, location=(0, 0, 0))
    blade = bpy.context.active_object
    blade.name = "BatBlade"
    blade.scale = (0.108 * 0.1, 0.038 * 0.1, 0.52 * 0.1)  # 108mm x 38mm x 520mm
    blade.location.z = 0.52 * 0.1 / 2
    mat_blade = create_material("BatBladeMat", COLORS["bat_willow"], roughness=0.4)
    blade.data.materials.append(mat_blade)
    bat_coll.objects.link(blade)
    bpy.context.scene.collection.objects.unlink(blade)
    
    # Bat handle
    bpy.ops.mesh.primitive_cylinder_add(
        radius=0.025 * 0.1, depth=0.28 * 0.1,
        location=(0, 0, 0.52 * 0.1 + 0.14 * 0.1)
    )
    handle = bpy.context.active_object
    handle.name = "BatHandle"
    mat_handle = create_material("BatHandleMat", COLORS["bat_handle"], roughness=0.5)
    handle.data.materials.append(mat_handle)
    bat_coll.objects.link(handle)
    bpy.context.scene.collection.objects.unlink(handle)
    handle.parent = blade
    
    # Grip (rubber)
    bpy.ops.mesh.primitive_cylinder_add(
        radius=0.028 * 0.1, depth=0.26 * 0.1,
        location=(0, 0, 0.52 * 0.1 + 0.14 * 0.1)
    )
    grip = bpy.context.active_object
    grip.name = "BatGrip"
    mat_grip = create_material("GripMat", (0.1, 0.1, 0.1, 1), roughness=0.9)
    grip.data.materials.append(mat_grip)
    bat_coll.objects.link(grip)
    bpy.context.scene.collection.objects.unlink(grip)
    grip.parent = blade
    
    return blade


def build_ground():
    """Create outfield and boundary."""
    ground_coll = create_collection("Ground")
    
    # Outfield plane
    bpy.ops.mesh.primitive_plane_add(size=200, location=(0, 0, -0.01))
    ground = bpy.context.active_object
    ground.name = "Outfield"
    mat_ground = create_material("GroundMat", COLORS["ground_dark"], roughness=0.95)
    ground.data.materials.append(mat_ground)
    ground_coll.objects.link(ground)
    bpy.context.scene.collection.objects.unlink(ground)
    
    return ground


def build_sky_dome():
    """Create sky dome with gradient."""
    sky_coll = create_collection("Sky")
    
    bpy.ops.mesh.primitive_uv_sphere_add(radius=50, location=(0, 0, 0))
    sky = bpy.context.active_object
    sky.name = "SkyDome"
    sky.scale = (1, 1, 0.6)  # Flatten slightly
    
    # Flip normals inward
    bpy.context.view_layer.objects.active = sky
    bpy.ops.object.mode_set(mode='EDIT')
    bpy.ops.mesh.select_all(action='SELECT')
    bpy.ops.mesh.flip_normals()
    bpy.ops.object.mode_set(mode='OBJECT')
    
    # Gradient material
    mat_sky = bpy.data.materials.new(name="SkyMat")
    mat_sky.use_nodes = True
    nodes = mat_sky.node_tree.nodes
    links = mat_sky.node_tree.links
    
    for node in nodes:
        nodes.remove(node)
    
    output = nodes.new('ShaderNodeOutputMaterial')
    output.location = (400, 0)
    
    # Sky texture node
    sky_tex = nodes.new('ShaderNodeTexSky')
    sky_tex.location = (-400, 0)
    sky_tex.sun_direction = (0.3, -0.5, 1)
    sky_tex.turbidity = 2.5
    sky_tex.ground_albedo = 0.3
    
    links.new(sky_tex.outputs['Color'], output.inputs['Surface'])
    
    sky.data.materials.append(mat_sky)
    sky_coll.objects.link(sky)
    bpy.context.scene.collection.objects.unlink(sky)
    
    return sky


def setup_camera():
    """Setup 9:16 vertical camera."""
    cam_coll = create_collection("Camera")
    
    bpy.ops.object.camera_add(location=(0, -12, 6), rotation=(math.radians(65), 0, 0))
    cam = bpy.context.active_object
    cam.name = "ReelCamera"
    cam.data.type = 'PERSP'
    cam.data.lens = 35  # Wide for vertical
    cam.data.sensor_fit = 'VERTICAL'
    cam.data.sensor_height = 18  # Matches 9:16
    cam_coll.objects.link(cam)
    bpy.context.scene.collection.objects.unlink(cam)
    
    bpy.context.scene.camera = cam
    return cam


def setup_lighting():
    """Three-point lighting for dramatic cricket look."""
    light_coll = create_collection("Lighting")
    
    # Key light - sun
    bpy.ops.object.light_add(type='SUN', location=(10, -10, 20))
    sun = bpy.context.active_object
    sun.name = "SunKey"
    sun.data.energy = 5.0
    sun.data.color = (1.0, 0.95, 0.85)
    sun.data.angle = math.radians(0.53)
    sun.rotation_euler = (math.radians(-45), 0, math.radians(30))
    light_coll.objects.link(sun)
    bpy.context.scene.collection.objects.unlink(sun)
    
    # Fill light
    bpy.ops.object.light_add(type='AREA', location=(-8, -5, 5))
    fill = bpy.context.active_object
    fill.name = "FillLight"
    fill.data.energy = 80
    fill.data.color = (0.8, 0.9, 1.0)
    fill.data.size = 5
    fill.data.shape = 'RECTANGLE'
    fill.rotation_euler = (math.radians(-30), 0, math.radians(-45))
    light_coll.objects.link(fill)
    bpy.context.scene.collection.objects.unlink(fill)
    
    # Rim light
    bpy.ops.object.light_add(type='AREA', location=(0, 10, 8))
    rim = bpy.context.active_object
    rim.name = "RimLight"
    rim.data.energy = 120
    rim.data.color = (1.0, 0.85, 0.7)
    rim.data.size = 3
    rim.data.shape = 'RECTANGLE'
    rim.rotation_euler = (math.radians(60), 0, 0)
    light_coll.objects.link(rim)
    bpy.context.scene.collection.objects.unlink(rim)
    
    return sun, fill, rim


# ============================================================
# ANIMATION: COVER DRIVE
# ============================================================
def animate_cover_drive(ball, bat, stumps_bowler, stumps_striker):
    """Animate a cover drive shot sequence."""
    scene = bpy.context.scene
    
    # Key frames (30fps)
    # Frame 1-15: Ball bowls from bowler's end
    # Frame 15-25: Ball travels, batsman prepares
    # Frame 25-35: Contact - cover drive
    # Frame 35-50: Ball races to boundary, follow-through
    # Frame 50-90: Ball settles, bat rests
    
    # BALL ANIMATION
    # Start at bowler's end
    ball.location = (0, -10, 0.5)
    ball.keyframe_insert(data_path="location", frame=1)
    
    # Release point
    ball.location = (0, -8, 1.8)
    ball.keyframe_insert(data_path="location", frame=12)
    
    # Pitch bounce
    ball.location = (0.2, -0.5, 0.1)
    ball.keyframe_insert(data_path="location", frame=22)
    
    # Contact point (cover drive - off side)
    ball.location = (1.5, 1.0, 0.6)
    ball.keyframe_insert(data_path="location", frame=28)
    
    # Racing to boundary
    ball.location = (6, 4, 0.1)
    ball.keyframe_insert(data_path="location", frame=40)
    
    # Stop at boundary
    ball.location = (8, 5, 0.05)
    ball.keyframe_insert(data_path="location", frame=55)
    
    # Ball rotation (spin)
    ball.rotation_euler = (0, 0, 0)
    ball.keyframe_insert(data_path="rotation_euler", frame=1)
    ball.rotation_euler = (math.radians(720), math.radians(360), 0)
    ball.keyframe_insert(data_path="rotation_euler", frame=55)
    
    # BAT ANIMATION
    # Initial stance
    bat.location = (-0.5, 0.5, 0)
    bat.rotation_euler = (0, 0, math.radians(-30))
    bat.keyframe_insert(data_path="location", frame=1)
    bat.keyframe_insert(data_path="rotation_euler", frame=1)
    
    # Backlift (frames 10-20)
    bat.location = (-0.8, 0.3, 1.2)
    bat.rotation_euler = (math.radians(-20), math.radians(15), math.radians(-60))
    bat.keyframe_insert(data_path="location", frame=18)
    bat.keyframe_insert(data_path="rotation_euler", frame=18)
    
    # Downswing - contact at frame 28
    bat.location = (0.2, 0.8, 0.4)
    bat.rotation_euler = (math.radians(10), math.radians(-10), math.radians(45))
    bat.keyframe_insert(data_path="location", frame=28)
    bat.keyframe_insert(data_path="rotation_euler", frame=28)
    
    # Follow through
    bat.location = (1.5, 1.5, 1.5)
    bat.rotation_euler = (math.radians(30), math.radians(-30), math.radians(120))
    bat.keyframe_insert(data_path="location", frame=38)
    bat.keyframe_insert(data_path="rotation_euler", frame=38)
    
    # Rest position
    bat.location = (1.0, 1.2, 0.8)
    bat.rotation_euler = (math.radians(15), math.radians(-15), math.radians(90))
    bat.keyframe_insert(data_path="location", frame=55)
    bat.keyframe_insert(data_path="rotation_euler", frame=55)
    
    # Set interpolation to smooth
    for obj in [ball, bat]:
        if obj.animation_data and obj.animation_data.action:
            for fcurve in obj.animation_data.action.fcurves:
                for kf in fcurve.keyframe_points:
                    kf.interpolation = 'BEZIER'
                    kf.handle_left_type = 'AUTO'
                    kf.handle_right_type = 'AUTO'


def add_camera_shake(camera):
    """Add subtle camera shake on contact."""
    # Add noise modifier to camera location
    if camera.animation_data and camera.animation_data.action:
        for fcurve in camera.animation_data.action.fcurves:
            if fcurve.data_path == "location":
                modifier = fcurve.modifiers.new('NOISE')
                modifier.scale = 30
                modifier.strength = 0.05
                modifier.offset = 28  # Start shake at contact frame


def add_particle_dust(contact_point):
    """Add dust particles at ball pitch/bounce."""
    bpy.ops.object.effector_add(type='PARTICLE_SYSTEM', location=contact_point)
    psys_obj = bpy.context.active_object
    psys_obj.name = "PitchDust"
    
    psys = psys_obj.modifiers.new(name="DustParticles", type='PARTICLE_SYSTEM')
    psys.settings.count = 200
    psys.settings.frame_start = 20
    psys.settings.frame_end = 25
    psys.settings.lifetime = 15
    psys.settings.emit_from = 'VOLUME'
    psys.settings.particle_size = 0.02
    psys.settings.size_random = 0.5
    psys.settings.use_rotations = True
    psys.settings.rotation_mode = 'NONE'
    
    # Physics
    psys.settings.physics_type = 'NEWTON'
    psys.settings.mass = 0.01
    psys.settings.drag_factor = 0.1
    psys.settings.brownian_factor = 0.5
    
    # Velocity
    psys.settings.normal_factor = 0.5
    psys.settings.tangent_factor = 0.1
    
    # Material for particles
    mat_dust = create_material("DustMat", (0.4, 0.35, 0.3, 0.6), roughness=1.0)
    psys.settings.material = 0
    if psys_obj.data.materials:
        psys_obj.data.materials[0] = mat_dust
    else:
        psys_obj.data.materials.append(mat_dust)


# ============================================================
# COMPOSITING NODES (Post-processing)
# ============================================================
def setup_compositing():
    """Add color grading and effects."""
    scene = bpy.context.scene
    scene.use_nodes = True
    tree = scene.node_tree
    
    # Clear existing
    for node in tree.nodes:
        tree.nodes.remove(node)
    
    # Nodes
    rl = tree.nodes.new('CompositorNodeRLayers')
    rl.location = (-400, 0)
    
    # Color balance for cinematic look
    cb = tree.nodes.new('CompositorNodeColorBalance')
    cb.location = (-100, 100)
    cb.correction_method = 'LIFT_GAMMA_GAIN'
    # Lift (shadows) - teal
    cb.lift = [0.1, 0.15, 0.2]
    # Gamma (midtones) - warm
    cb.gamma = [1.1, 1.0, 0.9]
    # Gain (highlights) - golden hour
    cb.gain = [1.15, 1.05, 0.95]
    
    # Contrast/brightness
    bc = tree.nodes.new('CompositorNodeBrightContrast')
    bc.location = (200, 0)
    bc.contrast = 0.15
    bc.brightness = 0.02
    
    # Vignette
    vign = tree.nodes.new('CompositorNodeVignette')
    vign.location = (400, 0)
    vign.intensity = 0.3
    vign.size = 0.8
    
    comp = tree.nodes.new('CompositorNodeComposite')
    comp.location = (600, 0)
    
    # Links
    links = tree.links
    links.new(rl.outputs['Image'], cb.inputs['Image'])
    links.new(cb.outputs['Image'], bc.inputs['Image'])
    links.new(bc.outputs['Image'], vign.inputs['Image'])
    links.new(vign.outputs['Image'], comp.inputs['Image'])


# ============================================================
# MAIN EXECUTION
# ============================================================
def main():
    print("=" * 60)
    print("CRICKET COVER DRIVE ANIMATION - BLENDER PYTHON")
    print("=" * 60)
    
    # Clear and setup
    print("Clearing scene...")
    clear_scene()
    
    print("Setting render settings...")
    set_render_settings()
    
    print("Building scene...")
    build_pitch()
    build_stumps(0, -10 * 0.1, "_Bowler")
    build_stumps(0, 10 * 0.1, "_Striker")
    ball, seam = build_ball()
    bat = build_bat()
    build_ground()
    build_sky_dome()
    cam = setup_camera()
    setup_lighting()
    
    print("Animating cover drive...")
    animate_cover_drive(ball, bat, None, None)
    
    print("Adding camera shake...")
    add_camera_shake(cam)
    
    print("Adding dust particles...")
    add_particle_dust(Vector((0.2, -0.5, 0.1)))
    
    print("Setting up compositing...")
    setup_compositing()
    
    print(f"Rendering to {OUTPUT_PATH}...")
    bpy.ops.render.render(animation=True)
    
    print("=" * 60)
    print("DONE! Output:", OUTPUT_PATH)
    print("=" * 60)


if __name__ == "__main__":
    main()