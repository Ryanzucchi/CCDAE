from app.rendering_engine.camera import DEFAULT_EIGHT_PERSPECTIVES, compute_camera_pose


def test_eight_default_perspectives_cover_45_degree_increments():
    assert len(DEFAULT_EIGHT_PERSPECTIVES) == 8
    headings = [p.heading for p in DEFAULT_EIGHT_PERSPECTIVES]
    assert headings == [0.0, 45.0, 90.0, 135.0, 180.0, 225.0, 270.0, 315.0]
    assert all(p.pitch == -45.0 for p in DEFAULT_EIGHT_PERSPECTIVES)


def test_fixed_and_orbit_camera_modes_behave_distinctly():
    persp = DEFAULT_EIGHT_PERSPECTIVES[0]  # north, heading=0
    fixed = compute_camera_pose(target_lat=-15.6014, target_lon=-56.0979, perspective=persp, mode="fixed", altitude=120.0)
    orbit = compute_camera_pose(target_lat=-15.6014, target_lon=-56.0979, perspective=persp, mode="orbit", altitude=120.0, distance=100.0)

    assert fixed.latitude == -15.6014
    assert fixed.longitude == -56.0979
    # Orbit north (heading 0) places camera south of target
    assert orbit.latitude < -15.6014
    assert abs(orbit.longitude - (-56.0979)) < 1e-6
