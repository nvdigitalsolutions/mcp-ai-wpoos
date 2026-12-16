<?php
/**
 * Progress oracle fixture: 4-lesson diamond graph.
 *
 * @package WP_MCP_AI_Pro
 *
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

return array(
	'lessons'   =>
	array(
		0 =>
		array(
			'id'            => 1,
			'slug'          => 'a',
			'title'         => 'Lesson A',
			'order'         => 0,
			'status'        => 'published',
			'prerequisites' =>
			array(),
			'competencies'  =>
			array(
				0 => 'CTRL-01',
			),
		),
		1 =>
		array(
			'id'            => 2,
			'slug'          => 'b',
			'title'         => 'Lesson B',
			'order'         => 1,
			'status'        => 'published',
			'prerequisites' =>
			array(
				0 => 1,
			),
			'competencies'  =>
			array(
				0 => 'CTRL-02',
			),
		),
		2 =>
		array(
			'id'            => 3,
			'slug'          => 'c',
			'title'         => 'Lesson C',
			'order'         => 2,
			'status'        => 'published',
			'prerequisites' =>
			array(
				0 => 1,
			),
			'competencies'  =>
			array(
				0 => 'CTRL-03',
			),
		),
		3 =>
		array(
			'id'            => 4,
			'slug'          => 'd',
			'title'         => 'Lesson D',
			'order'         => 3,
			'status'        => 'published',
			'prerequisites' =>
			array(
				0 => 2,
				1 => 3,
			),
			'competencies'  =>
			array(
				0 => 'CTRL-04',
			),
		),
	),
	'checkoffs' =>
	array(
		0 =>
		array(
			'trainee_id' => 10,
			'lesson_id'  => 1,
			'status'     => 'passed',
			'attempt'    => 1,
			'evidence'   =>
			array(
				0 =>
				array(
					'type' => 'pr',
					'url'  => 'https://github.com/team/robot/pull/1',
				),
			),
			'notes'      => '',
		),
		1 =>
		array(
			'trainee_id' => 10,
			'lesson_id'  => 2,
			'status'     => 'passed',
			'attempt'    => 1,
			'evidence'   =>
			array(
				0 =>
				array(
					'type' => 'pr',
					'url'  => 'https://github.com/team/robot/pull/2',
				),
			),
			'notes'      => '',
		),
		2 =>
		array(
			'trainee_id' => 99,
			'lesson_id'  => 3,
			'status'     => 'passed',
			'attempt'    => 1,
			'evidence'   =>
			array(),
			'notes'      => '',
		),
		3 =>
		array(
			'trainee_id' => 20,
			'lesson_id'  => 1,
			'status'     => 'returned',
			'attempt'    => 2,
			'evidence'   =>
			array(),
			'notes'      => 'Add a test for the command binding.',
		),
		4 =>
		array(
			'trainee_id' => 30,
			'lesson_id'  => 1,
			'status'     => 'passed',
			'attempt'    => 1,
			'evidence'   =>
			array(
				0 =>
				array(
					'type' => 'sim_log',
				),
			),
			'notes'      => '',
		),
		5 =>
		array(
			'trainee_id' => 30,
			'lesson_id'  => 2,
			'status'     => 'passed',
			'attempt'    => 1,
			'evidence'   =>
			array(
				0 =>
				array(
					'type' => 'sim_log',
				),
			),
			'notes'      => '',
		),
		6 =>
		array(
			'trainee_id' => 30,
			'lesson_id'  => 3,
			'status'     => 'passed',
			'attempt'    => 1,
			'evidence'   =>
			array(
				0 =>
				array(
					'type' => 'sim_log',
				),
			),
			'notes'      => '',
		),
		7 =>
		array(
			'trainee_id' => 30,
			'lesson_id'  => 4,
			'status'     => 'waived',
			'attempt'    => 1,
			'evidence'   =>
			array(),
			'notes'      => '',
		),
	),
	'sessions'  =>
	array(
		0 =>
		array(
			'id'         => 100,
			'status'     => 'completed',
			'attendance' =>
			array(
				0 =>
				array(
					'trainee_id' => 10,
					'status'     => 'present',
				),
				1 =>
				array(
					'trainee_id' => 99,
					'status'     => 'absent',
				),
			),
		),
		1 =>
		array(
			'id'         => 101,
			'status'     => 'completed',
			'attendance' =>
			array(
				0 =>
				array(
					'trainee_id' => 10,
					'status'     => 'late',
				),
			),
		),
		2 =>
		array(
			'id'         => 102,
			'status'     => 'scheduled',
			'attendance' =>
			array(
				0 =>
				array(
					'trainee_id' => 10,
					'status'     => 'absent',
				),
			),
		),
	),
);
