# Cricket 3D Animation Pipeline

Two approaches for generating cricket reels/shorts with 3D character animation.

---

## 🎯 Option 1: Blender Python (Production Quality)

**File:** `cricket_animation/blender_cricket_shot.py`

### Requirements
- Blender 4.0+
- FFmpeg installed (for MP4 export)

### Run in Blender GUI
1. Open Blender
2. File → Run Script → Select `blender_cricket_shot.py`
3. Check output at `/tmp/cricket_cover_drive.mp4`

### Run Headless (CI/CD / Server)
```bash
blender -b -P cricket_animation/blender_cricket_shot.py
```

### Output
- **Resolution:** 720x1280 (9:16 vertical for Reels/Shorts)
- **Duration:** 3 seconds @ 30fps = 90 frames
- **Format:** MP4 H.264
- **Features:** Pitch, stumps, ball physics, bat animation, dust particles, cinematic lighting, color grading

### Customize Shots
Edit the `animate_cover_drive()` function to create:
- Pull shot
- Straight drive  
- Cut shot
- Slog sweep
- Helicopter shot

---

## 🌐 Option 2: Three.js (Browser Prototype)

**File:** `cricket_animation/threejs_cricket.html`

### Run
```bash
# Option 1: Open directly in browser
open cricket_animation/threejs_cricket.html

# Option 2: Serve locally
cd cricket_animation && python3 -m http.server 8080
# Then open http://localhost:8080/threejs_cricket.html
```

### Features
- 5 shot types: Cover Drive, Pull Shot, Straight Drive, Cut Shot, Slog Sweep
- Real-time procedural animation (no keyframe files)
- Particle systems: dust on bounce, boundary celebration
- Multiple camera angles
- Post-processing: Bloom, Film grain, Tone mapping
- Keyboard controls: Space=Play/Pause, ←/→=Scrub, R=Reset
- 9:16 vertical aspect ratio auto-detect

### Controls UI
- Shot selector buttons
- Speed slider (0.1x - 3x)
- Camera angle selector
- Timeline scrubber with phase markers
- Frame counter

---

## 🔄 Integration with Laravel App

### Data Flow
```
Laravel Article → ReelScriptService → Shot Data → Blender/Three.js → MP4 → Social Publish
```

### Example: Auto-generate from Match Data
```python
# In Blender script, replace hardcoded animation with:
def animate_from_match_data(ball_data, bat_data, shot_type):
    # ball_data: {speed, angle, swing, spin, pitch_x, pitch_y}
    # bat_data: {shot_type, timing, power, angle}
    pass
```

### Laravel Controller Integration
```php
// app/Http/Controllers/ReelStudioController.php
public function generate3DReel(Request $request) {
    $shotData = [
        'shot_type' => $request->shot_type, // cover_drive, pull, etc.
        'ball_speed' => $request->ball_speed,
        'pitch_location' => $request->pitch_location,
        'bat_timing' => $request->bat_timing,
    ];
    
    // Queue Blender render job
    Render3DReelJob::dispatch($shotData);
    
    return response()->json(['status' => 'queued']);
}
```

---

## 📦 Next Steps for Production

### 1. Character Rigging (Need 3D Artist)
- Use **Mixamo** for auto-rigged cricket players
- Or **ReadyPlayerMe** avatars
- Import FBX/GLB into Blender/Three.js

### 2. Animation Library
Build reusable actions:
```python
# Blender actions library
actions = {
    "bowl_fast": "bowl_fast_action",
    "bowl_spin": "bowl_spin_action", 
    "bat_cover_drive": "cover_drive_action",
    "bat_pull": "pull_shot_action",
    "field_catch": "catch_action",
    "appeal": "appeal_action",
    "celebrate": "celebration_action",
}
```

### 3. Physics-Based Ball
```python
# Realistic ball physics
def calculate_ball_trajectory(speed, angle, swing, spin, pitch_condition):
    # Magnus effect for swing/spin
    # Pitch degradation over overs
    # Weather conditions
    pass
```

### 4. Batch Render Pipeline
```yaml
# GitHub Actions / GitLab CI
jobs:
  render-reels:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v4
      - name: Install Blender
        run: sudo apt-get install blender
      - name: Render all shots
        run: |
          for shot in cover_drive pull straight_drive cut slog_sweep; do
            blender -b -P render_shot.py -- $shot
          done
      - name: Upload to storage
        run: aws s3 sync output/ s3://cricapp-reels/
```

### 5. AI-Assisted Generation
- Use **LLM** to convert match commentary → shot sequence
- Use **Runway/Kling** for background crowd/stadium
- Composite 3D action + AI background

---

## 💰 Cost Estimate for $100/3 Months

| Item | Cost | Notes |
|------|------|-------|
| Blender | Free | Open source |
| Three.js | Free | MIT license |
| Mixamo rigs | Free | Adobe account |
| Cloud rendering | ~$20/mo | GPU instances (spot) |
| Storage/CDN | ~$10/mo | S3 + CloudFront |
| Domain/SSL | ~$15/yr | Namecheap/Cloudflare |
| **Total** | **~$90/3mo** | Fits budget! |

---

## 🚀 Quick Start

```bash
# 1. Test Three.js prototype (instant)
cd /var/www/html/live-cricket-app
python3 -m http.server 8080 -d cricket_animation
# Open http://localhost:8080/threejs_cricket.html

# 2. Test Blender render (requires Blender installed)
blender -b -P cricket_animation/blender_cricket_shot.py
# Check /tmp/cricket_cover_drive.mp4

# 3. Customize shot types in both files
# 4. Integrate with Laravel ReelStudioController
# 5. Set up render queue for batch production
```

---

## 📚 Learning Resources

- **Blender Python API:** https://docs.blender.org/api/current/
- **Three.js Animation:** https://threejs.org/manual/#en/animation-system
- **Cricket Physics:** https://en.wikipedia.org/wiki/Physics_of_cricket
- **Mixamo:** https://www.mixamo.com/
- **Runway Gen-3:** https://runwayml.com/