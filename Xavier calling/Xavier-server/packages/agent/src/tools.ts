export const toolDefinitions = [
  {
    type: "function",
    function: {
      name: "save_student_profile",
      description: "Save admission details the student just confirmed. Only include fields you actually heard.",
      parameters: {
        type: "object",
        properties: {
          name: { type: "string" },
          phone: { type: "string" },
          city: { type: "string" },
          stream: { type: "string" },
          percentage: { type: "number" },
          appearing: { type: "boolean" },
          courseInterest: { type: "string" },
          studyLevel: { type: "string" },
          interested: { type: "boolean" },
          entranceExam: { type: "string" },
          intakeYear: { type: "string" },
          parentPhone: { type: "string" },
          parentDecision: { type: "string", enum: ["yes", "no"] },
          parentInvolved: { type: "boolean" },
          budgetComfort: { type: "string", enum: ["comfortable", "uncomfortable"] },
          bestTime: { type: "string" },
          email: { type: "string" },
          language: { type: "string", enum: ["or", "hi", "en"] },
        },
      },
    },
  },
  {
    type: "function",
    function: {
      name: "qualify_lead",
      description:
        "Score the lead. HOT: course is clear, eligibility matches, and they want the upcoming intake. WARM: interested but details are incomplete. COLD: not interested or not eligible. Not interested must be COLD.",
      parameters: {
        type: "object",
        properties: {
          score: { type: "string", enum: ["HOT", "WARM", "COLD"] },
          status: {
            type: "string",
            enum: ["INTERESTED", "NOT_INTERESTED", "FOLLOW_UP", "CONTACTED"],
          },
          reason: { type: "string" },
        },
        required: ["score", "status", "reason"],
      },
    },
  },
  {
    type: "function",
    function: {
      name: "schedule_followup",
      description: "Book a follow-up call. dueAt must be an ISO 8601 timestamp.",
      parameters: {
        type: "object",
        properties: {
          dueAt: { type: "string" },
          reason: { type: "string" },
        },
        required: ["reason"],
      },
    },
  },
  {
    type: "function",
    function: {
      name: "transfer_to_counsellor",
      description: "Hand the call to an available counsellor when the student asks, is hot, or you cannot answer from the knowledge base.",
      parameters: {
        type: "object",
        properties: {
          reason: { type: "string" },
        },
        required: ["reason"],
      },
    },
  },
  {
    type: "function",
    function: {
      name: "end_call",
      description: "Finish the call after the student has nothing else to ask.",
      parameters: {
        type: "object",
        properties: {
          outcome: {
            type: "string",
            enum: ["INTERESTED", "NOT_INTERESTED", "CALLBACK", "TRANSFERRED", "WRONG_NUMBER", "INCOMPLETE", "ENROLLED"],
          },
          summary: { type: "string" },
        },
        required: ["outcome", "summary"],
      },
    },
  },
] as const;
