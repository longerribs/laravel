Skill File
Purpose: Extend AI agent capabilities with custom tools/functions (analogous to "Agent Skills" in the docs).

Enables agents to perform domain-specific tasks beyond code generation
Allows integration of external APIs or custom logic
Prompt File
Purpose: Reusable, task-specific templates for chat interactions.

Can reference and reuse instruction files to avoid duplication
Useful for repetitive workflows (code review, commit messages, documentation)
More focused than instructions—applied per-task, not globally
Custom Agent
Purpose: Build specialized AI assistants for specific workflows or domains.

Can combine instructions, skills, and prompt templates
Routes to different agents based on task type
Useful in monorepos or when you need role-specific AI behavior
Quick Decision Tree
Need global coding rules? → Instructions file
Need a reusable template for a specific task? → Prompt file
Need to add custom capabilities to the agent? → Skill file / Custom agent
Need role-specific AI for different parts of your project? → Custom agent
Your #codebase already has copilot-instructions.md—that's the right start for project-wide guidance. Would you like to add task-specific prompts or a custom agent?

